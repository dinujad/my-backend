<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreProductRequest;
use App\Http\Requests\Admin\UpdateProductRequest;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Tag;
use App\Support\ProductMediaPath;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $categoryId = (int) $request->query('category_id', 0);
        $status = (string) $request->query('status', '');
        $homeFlag = (string) $request->query('home_flag', '');

        $products = Product::with(['category', 'brand', 'variations'])
            ->when($search !== '', function ($query) use ($search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('slug', 'like', "%{$search}%")
                        ->orWhere('sku', 'like', "%{$search}%")
                        ->orWhereHas('category', fn ($cq) => $cq->where('name', 'like', "%{$search}%"));
                });
            })
            ->when($categoryId > 0, fn ($query) => $query->inCategory(fn ($c) => $c->whereKey($categoryId)))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($homeFlag !== '', function ($query) use ($homeFlag) {
                $map = [
                    'special' => 'is_special_offer',
                    'featured' => 'is_featured',
                    'sale' => 'is_on_sale',
                    'top' => 'is_top_rated',
                ];
                if (isset($map[$homeFlag])) {
                    $query->where($map[$homeFlag], true);
                }
            })
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $categories = Category::active()->orderBy('name')->get(['id', 'name']);
        $filters = [
            'q' => $search,
            'category_id' => $categoryId > 0 ? $categoryId : null,
            'status' => in_array($status, ['active', 'inactive'], true) ? $status : '',
            'home_flag' => in_array($homeFlag, ['special', 'featured', 'sale', 'top'], true) ? $homeFlag : '',
        ];

        return view('admin.products.index', compact('products', 'categories', 'filters'));
    }

    public function create(): View
    {
        $categories = Category::active()->orderBy('name')->get();
        $brands = Brand::orderBy('name')->get();
        $tags = Tag::orderBy('name')->get();

        return view('admin.products.create', compact('categories', 'brands', 'tags'));
    }

    public function store(StoreProductRequest $request): RedirectResponse
    {
        $data = $request->validated();

        unset($data['legacy_slugs']);
        $categoryIds = $this->takeCategoryIds($data);

        if ($data['price_on_request'] ?? false) {
            $data['price'] ??= 0;
        }

        // Map admin form "Sale price" → DB column "compare_price"
        if (array_key_exists('sale_price', $data)) {
            $data['compare_price'] = $data['sale_price'];
            unset($data['sale_price']);
        }

        $data['slug'] = Product::slugForStorage($data['slug'] ?? null, $data['name']);
        $data['legacy_slugs'] = [];

        $booleans = [
            'manage_stock', 'allow_backorders', 'sold_individually', 'is_fragile',
            'enable_reviews', 'is_downloadable', 'is_virtual', 'is_active', 'is_featured',
            'is_special_offer', 'is_on_sale', 'is_top_rated',
        ];
        foreach ($booleans as $field) {
            if ($field === 'is_active' && ! $request->has('is_active')) {
                // Create form historically omitted this checkbox — default published products to active.
                $data[$field] = ($data['status'] ?? 'published') === 'published';
            } else {
                $data[$field] = $request->boolean($field);
            }
        }

        $data['min_purchase'] = max(1, (int) ($data['min_purchase'] ?? 1));
        if (array_key_exists('max_purchase', $data) && ($data['max_purchase'] === null || $data['max_purchase'] === '')) {
            $data['max_purchase'] = null;
        }

        $data['seo_data'] = [
            'seo_title' => $request->input('seo_title'),
            'seo_description' => $request->input('seo_description'),
            'focus_keyword' => $request->input('focus_keyword'),
            'main_image_alt' => $request->input('main_image_alt'),
        ];

        if ($request->filled('attributes_config')) {
            $data['attributes_config'] = json_decode($request->input('attributes_config'), true);
        }

        $data['page_settings'] = $this->normalizePageSettings($request->input('page_settings', []));
        $data['customization_settings'] = $this->normalizeCustomizationSettings($request->input('customization_settings', []));

        $this->guardSpecialOfferLimit($data['is_special_offer'] ?? false);

        $product = Product::create($data);
        $product->syncCategories($product->category_id, $categoryIds);

        if ($request->has('tags')) {
            $product->tags()->sync($request->input('tags'));
        }

        // Sync allowed payment methods
        $product->paymentMethods()->sync($request->input('payment_method_ids', []));

        if ($request->hasFile('main_image')) {
            $path = ProductMediaPath::storeUpload($request->file('main_image'), 'products');
            $product->update(['image' => 'storage/' . $path]);
        }

        $this->syncImages($product, $request);
        $this->syncPriceTiers($product, null, $request->boolean('enable_tier_pricing'), $request->input('price_tiers', []));
        $this->syncVariations($product, $request->input('variations', []), $request->file('variations', []));
        $this->syncCustomizationFields($product, $request->input('customization_fields', []));
        $this->syncAdditionalServices($product, $request->input('additional_services', []));

        return redirect()->route('admin.products.index')->with('success', 'Product created successfully.');
    }

    public function edit(Product $product): View
    {
        $categories = Category::active()->orderBy('name')->get();
        $brands = Brand::orderBy('name')->get();
        $tags = Tag::orderBy('name')->get();

        $product->load(['categories', 'tags', 'variations.attributeValues', 'images', 'priceTiers', 'variations.images', 'variations.priceTiers', 'customizationFields', 'additionalServices']);

        $customizationFieldsForJs = $product->customizationFields
            ->map(function ($field) {
                $row = $field->toArray();
                $row['options'] = is_array($field->options)
                    ? implode(', ', $field->options)
                    : ($field->options ?? '');

                return $row;
            })
            ->values()
            ->all();

        // Precompute for Blade: @json() breaks on nested single-quoted strings (Blade compiler bug).
        // Cast hide_* to real booleans — string "0" is truthy in JS and was incorrectly ticking all boxes.
        $pageSettingsForJs = $this->pageSettingsForAlpine(
            old('page_settings', $product->page_settings ?? [])
        );

        $defaultCustomizationSettings = [
            'enabled' => false,
            'title' => 'Customize this product',
            'flat_fee' => 0,
            'is_required' => false,
            'use_popup' => false,
            'popup_button_label' => '',
        ];
        $rawCustSettings = old('customization_settings', $product->customization_settings ?? []);
        $mergedCustSettings = array_merge($defaultCustomizationSettings, is_array($rawCustSettings) ? $rawCustSettings : []);
        // Cast boolean fields to actual PHP booleans so @json() outputs true/false (not 0/1),
        // ensuring Alpine.js x-model correctly checks/unchecks the toggle on page load.
        $customizationSettingsForJs = array_merge($mergedCustSettings, [
            'enabled'     => (bool) ($mergedCustSettings['enabled'] ?? false),
            'is_required' => (bool) ($mergedCustSettings['is_required'] ?? false),
            'use_popup'   => (bool) ($mergedCustSettings['use_popup'] ?? false),
        ]);

        $variationsForJs = old('variations', $product->variations->map(fn ($v) => [
            'id' => $v->id,
            'sku' => $v->sku,
            'price' => $v->price,
            'sale_price' => $v->sale_price,
            'stock_quantity' => $v->stock_quantity,
            'stock_status' => $v->stock_status,
            'attributes' => $v->attributes ?? [],
            'has_image' => $v->images->count() > 0,
            'image_path' => $v->images->count() > 0 ? $v->images->first()->file_path : null,
            'image_url' => $v->images->count() > 0 ? ProductMediaPath::publicUrl($v->images->first()->file_path) : null,
            'enable_tier_pricing' => $v->priceTiers->count() > 0,
            'price_tiers' => $v->priceTiers->toArray(),
        ])->toArray());

        // Pre-encode gallery images — include web_url so R2/S3/local all render correctly in Blade.
        // Photos an option value (e.g. "Model 3") can point at: main image + gallery, in gallery order.
        $optionPhotoChoicesForJs = collect($product->image ? [[
            'key' => 'main',
            'url' => ProductMediaPath::publicUrl($product->image),
        ]] : [])->merge(
            $product->images->whereNull('product_variation_id')->sortBy('sort_order')->values()
                ->filter(fn ($img) => filled($img->file_path))
                ->map(fn ($img) => [
                    'key' => (string) $img->id,
                    'url' => ProductMediaPath::publicUrl($img->file_path),
                ])
        )->values()->map(fn ($c, $i) => $c + ['label' => 'Photo '.($i + 1)])->all();

        $existingGalleryImagesForJs = $product->images
            ->whereNull('product_variation_id')
            ->values()
            ->map(fn ($img) => [
                'id'       => $img->id,
                'file_path'=> $img->file_path,
                'web_url'  => ProductMediaPath::publicUrl($img->file_path),
                'alt_text' => $img->alt_text,
            ])
            ->toArray();

        $additionalServicesForJs = $product->additionalServices
            ->map(fn ($s) => [
                'id' => $s->id,
                'name' => $s->name,
                'description' => $s->description ?? '',
                'price' => (float) $s->price,
                'pricing_type' => $s->pricing_type === 'per_order' ? 'per_order' : 'per_item',
                'is_active' => (bool) $s->is_active,
            ])
            ->values()
            ->all();

        return view('admin.products.edit', compact(
            'product',
            'categories',
            'brands',
            'tags',
            'customizationFieldsForJs',
            'pageSettingsForJs',
            'customizationSettingsForJs',
            'variationsForJs',
            'existingGalleryImagesForJs',
            'optionPhotoChoicesForJs',
            'additionalServicesForJs',
        ));
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse
    {
        $data = $request->validated();

        unset($data['legacy_slugs']);
        $categoryIds = $this->takeCategoryIds($data);

        if (($data['price_on_request'] ?? $product->price_on_request) && ! isset($data['price'])) {
            unset($data['price']);
        }

        // Map admin form "Sale price" → DB column "compare_price"
        if (array_key_exists('sale_price', $data)) {
            $data['compare_price'] = $data['sale_price'];
            unset($data['sale_price']);
        }

        $oldSlug = $product->slug;
        $newSlug = Product::slugForStorage($data['slug'] ?? null, $data['name']);
        $data['slug'] = $newSlug;

        $legacy = $product->legacy_slugs;
        $legacy = is_array($legacy) ? array_values(array_unique(array_filter($legacy))) : [];
        if ($oldSlug !== $newSlug && $oldSlug !== '') {
            if (! in_array($oldSlug, $legacy, true)) {
                $legacy[] = $oldSlug;
            }
        }
        $data['legacy_slugs'] = array_values(array_filter(
            array_unique($legacy),
            fn ($s): bool => is_string($s) && $s !== '' && $s !== $newSlug
        ));

        $booleans = [
            'manage_stock', 'allow_backorders', 'sold_individually', 'is_fragile',
            'enable_reviews', 'is_downloadable', 'is_virtual', 'is_active', 'is_featured',
            'is_special_offer', 'is_on_sale', 'is_top_rated',
        ];
        foreach ($booleans as $field) {
            $data[$field] = $request->boolean($field);
        }

        $data['min_purchase'] = max(1, (int) ($data['min_purchase'] ?? $product->min_purchase ?? 1));
        if (array_key_exists('max_purchase', $data) && ($data['max_purchase'] === null || $data['max_purchase'] === '')) {
            $data['max_purchase'] = null;
        }

        $data['seo_data'] = [
            'seo_title' => $request->input('seo_title'),
            'seo_description' => $request->input('seo_description'),
            'focus_keyword' => $request->input('focus_keyword'),
            'main_image_alt' => $request->input('main_image_alt'),
        ];

        if ($request->filled('attributes_config')) {
            $data['attributes_config'] = json_decode($request->input('attributes_config'), true);
        }

        $data['page_settings'] = $this->normalizePageSettings($request->input('page_settings', []));
        $rawCustomization = $request->input('customization_settings', []);
        $data['customization_settings'] = $this->normalizeCustomizationSettings($rawCustomization);

        $this->guardSpecialOfferLimit($request->boolean('is_special_offer'), $product->id);

        \Log::info('ProductController@update customization debug', [
            'product_id'  => $product->id,
            'raw_input'   => $rawCustomization,
            'normalized'  => $data['customization_settings'],
        ]);

        $product->update($data);
        $product->syncCategories($product->category_id, $categoryIds);

        \Log::info('ProductController@update after save', [
            'product_id'             => $product->id,
            'saved_customization'    => $product->fresh()->customization_settings,
        ]);

        if ($request->has('tags')) {
            $product->tags()->sync($request->input('tags'));
        } else {
            $product->tags()->detach();
        }

        if ($request->hasFile('main_image')) {
            if ($product->image) {
                ProductMediaPath::deleteUpload($product->image);
            }
            $path = ProductMediaPath::storeUpload($request->file('main_image'), 'products');
            $product->update(['image' => 'storage/' . $path]);
        }

        $this->syncImages($product, $request);
        $this->syncPriceTiers($product, null, $request->boolean('enable_tier_pricing'), $request->input('price_tiers', []));
        $this->syncVariations($product, $request->input('variations', []), $request->file('variations', []));
        $this->syncCustomizationFields($product, $request->input('customization_fields', []));
        $this->syncAdditionalServices($product, $request->input('additional_services', []));

        // Sync allowed payment methods
        $product->paymentMethods()->sync($request->input('payment_method_ids', []));

        return redirect()->route('admin.products.index')->with('success', 'Product updated successfully.');
    }

    public function destroy(Product $product): RedirectResponse
    {
        foreach ($product->images as $img) {
            ProductMediaPath::deleteUpload($img->file_path);
        }
        $product->delete();

        return redirect()->route('admin.products.index')->with('success', 'Product deleted successfully.');
    }

    /**
     * Pulls the ticked categories out of the validated data (they are not a products
     * column) and makes sure category_id, the main category, is one of them.
     *
     * @return int[]
     */
    private function takeCategoryIds(array &$data): array
    {
        $ids = array_values(array_unique(array_map('intval', $data['category_ids'] ?? [])));
        unset($data['category_ids']);

        if (empty($data['category_id']) && $ids !== []) {
            $data['category_id'] = $ids[0];
        }

        return $ids;
    }

    private function syncImages(Product $product, $request)
    {
        // 1. Keep existing images (handle deletions)
        $existingImageIds = $request->input('existing_images', []);
        $existingImageAlts = $request->input('existing_image_alts', []);
        
        $imagesToDelete = $product->images()
                                  ->whereNull('product_variation_id')
                                  ->whereNotIn('id', $existingImageIds)
                                  ->get();
        
        foreach ($imagesToDelete as $img) {
            ProductMediaPath::deleteUpload($img->file_path);
            $img->delete();
        }

        if (!empty($existingImageIds)) {
            $keptImages = $product->images()
                ->whereNull('product_variation_id')
                ->whereIn('id', $existingImageIds)
                ->get();

            foreach ($keptImages as $img) {
                $img->update([
                    'alt_text' => isset($existingImageAlts[$img->id])
                        ? trim((string) $existingImageAlts[$img->id]) ?: null
                        : null,
                ]);
            }
        }

        // 2. Add new images
        if ($request->hasFile('product_images')) {
            $newImageAlts = $request->input('product_image_alts', []);
            foreach ($request->file('product_images') as $index => $file) {
                $path = ProductMediaPath::storeUpload($file, 'products');
                $product->images()->create([
                    'file_path' => 'storage/' . $path,
                    'type' => 'gallery',
                    'alt_text' => isset($newImageAlts[$index]) ? (trim((string) $newImageAlts[$index]) ?: null) : null,
                    'sort_order' => 0,
                ]);
            }
        }
    }

    private function syncPriceTiers(Product $product, $variationId, $isTierEnabled, array $tiers)
    {
        $query = $product->priceTiers();
        if ($variationId) {
            $query->where('product_variation_id', $variationId);
        } else {
            $query->whereNull('product_variation_id');
        }

        if (!$isTierEnabled || empty($tiers)) {
            $query->delete();
            return;
        }

        $query->delete();

        foreach ($tiers as $tierData) {
            if (empty($tierData['min_qty']) || empty($tierData['unit_price'])) {
                continue;
            }

            $product->priceTiers()->create([
                'product_variation_id' => $variationId,
                'min_qty' => $tierData['min_qty'],
                'max_qty' => !empty($tierData['max_qty']) ? $tierData['max_qty'] : null,
                'unit_price' => $tierData['unit_price'],
                'label' => $tierData['label'] ?? null,
                'status' => true,
            ]);
        }
    }

    /**
     * @param  array  $variationFiles  $request->file('variations'): uploads are not part of input(), so
     *                                 each variation's image_file comes from here, by the same index.
     */
    private function syncVariations(Product $product, array $variationsData, array $variationFiles = [])
    {
        if ($product->product_type !== 'variable') {
            $variations = $product->variations()->get();
            foreach ($variations as $var) {
                foreach ($var->images as $img) {
                    ProductMediaPath::deleteUpload($img->file_path);
                }
            }
            $product->variations()->delete();
            return;
        }

        $existingIds = [];

        foreach ($variationsData as $index => $varData) {
            $imageFile = $variationFiles[$index]['image_file'] ?? null;
            $rawId = $varData['id'] ?? null;
            $variationId = is_numeric($rawId) ? (int) $rawId : null;

            $payload = [
                'attributes' => $varData['attributes'] ?? null,
                'sku' => $varData['sku'] ?? null,
                'price' => $varData['price'] ?? 0,
                'sale_price' => $varData['sale_price'] ?? null,
                'stock_quantity' => $varData['stock_quantity'] ?? null,
                'stock_status' => $varData['stock_status'] ?? 'instock',
            ];

            if ($variationId && $product->variations()->whereKey($variationId)->exists()) {
                $variation = $product->variations()->find($variationId);
                $variation->update($payload);
            } else {
                $variation = $product->variations()->create($payload);
            }

            $existingIds[] = $variation->id;

            $varTierEnabled = filter_var($varData['enable_tier_pricing'] ?? false, FILTER_VALIDATE_BOOLEAN);
            $this->syncPriceTiers($product, $variation->id, $varTierEnabled, $varData['price_tiers'] ?? []);
            
            if ($imageFile instanceof \Illuminate\Http\UploadedFile) {
                $path = ProductMediaPath::storeUpload($imageFile, 'products/variations');
                foreach ($variation->images as $img) {
                     ProductMediaPath::deleteUpload($img->file_path);
                     $img->delete();
                }
                $variation->images()->create([
                    'product_id' => $product->id,
                    'file_path' => 'storage/' . $path,
                    'type' => 'variation'
                ]);
            }
        }

        $removedVars = $product->variations()->whereNotIn('id', $existingIds)->get();
        foreach($removedVars as $rv) {
            foreach ($rv->images as $img) {
                ProductMediaPath::deleteUpload($img->file_path);
                $img->delete();
            }
            $rv->delete();
        }
    }

    private function syncCustomizationFields(Product $product, array $fields)
    {
        $product->customizationFields()->delete();
        foreach ($fields as $index => $fieldData) {
            $product->customizationFields()->create([
                'label' => $fieldData['label'],
                'type' => $fieldData['type'],
                'is_required' => filter_var($fieldData['is_required'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'options' => !empty($fieldData['options']) ? array_map('trim', explode(',', $fieldData['options'])) : null,
                'accepted_extensions' => $fieldData['accepted_extensions'] ?? null,
                'sort_order' => $index,
            ]);
        }
    }

    private function syncAdditionalServices(Product $product, array $services): void
    {
        $product->additionalServices()->delete();
        foreach ($services as $index => $row) {
            $name = trim((string) ($row['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $product->additionalServices()->create([
                'name' => $name,
                'description' => isset($row['description']) ? trim((string) $row['description']) : null,
                'price' => max(0, (float) ($row['price'] ?? 0)),
                'pricing_type' => in_array($row['pricing_type'] ?? '', ['per_order', 'per_item'], true)
                    ? $row['pricing_type']
                    : 'per_item',
                'is_active' => filter_var($row['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'sort_order' => $index,
            ]);
        }
    }

    /**
     * Normalize page display settings from checkbox + hidden inputs.
     * Hide flags default to off (show content) unless explicitly checked.
     */
    private function normalizePageSettings(mixed $pageSettings): array
    {
        if (! is_array($pageSettings)) {
            $pageSettings = [];
        }

        $normalizeBool = function (mixed $v): bool {
            if (is_array($v)) {
                $v = end($v);
            }
            // Strict: only true/"1"/1 count as hide-on. String "0" must be false.
            return $v === true || $v === 1 || $v === '1';
        };

        $hideKeys = [
            'hide_short_desc',
            'hide_full_desc',
            'hide_tier_pricing',
            'hide_stock',
            'hide_sku',
            'hide_categories',
            'hide_related',
        ];

        $out = [
            'layout_style' => (string) ($pageSettings['layout_style'] ?? 'default'),
            'gallery_layout' => (string) ($pageSettings['gallery_layout'] ?? 'vertical'),
        ];

        foreach ($hideKeys as $key) {
            // Store as "0"/"1" for frontend checks that use == 1 / != 1
            $out[$key] = $normalizeBool($pageSettings[$key] ?? false) ? '1' : '0';
        }

        return $out;
    }

    /**
     * Page settings for Alpine x-model checkboxes (must be real booleans, not "0"/"1" strings).
     *
     * @param  mixed  $pageSettings
     * @return array<string, mixed>
     */
    private function pageSettingsForAlpine(mixed $pageSettings): array
    {
        $normalized = $this->normalizePageSettings($pageSettings);

        return [
            'hide_short_desc' => $normalized['hide_short_desc'] === '1',
            'hide_full_desc' => $normalized['hide_full_desc'] === '1',
            'hide_tier_pricing' => $normalized['hide_tier_pricing'] === '1',
            'hide_stock' => $normalized['hide_stock'] === '1',
            'hide_sku' => $normalized['hide_sku'] === '1',
            'hide_categories' => $normalized['hide_categories'] === '1',
            'hide_related' => $normalized['hide_related'] === '1',
            'layout_style' => $normalized['layout_style'],
            'gallery_layout' => $normalized['gallery_layout'],
        ];
    }

    /**
     * Normalize customization settings values coming from checkbox + hidden inputs.
     * Ensures frontend checks like `enabled == 1 || enabled === true` always work.
     */
    private function normalizeCustomizationSettings(mixed $customizationSettings): array
    {
        if (!is_array($customizationSettings)) {
            return [];
        }

        $normalizeBool = function (mixed $v): int {
            // Hidden + checkbox can sometimes submit as array; pick the last submitted value.
            if (is_array($v)) {
                $v = end($v);
            }

            $b = filter_var($v, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
            if ($b === null) {
                return ($v === 1 || $v === "1" || $v === true) ? 1 : 0;
            }

            return $b ? 1 : 0;
        };

        return [
            'enabled' => $normalizeBool($customizationSettings['enabled'] ?? false),
            'title' => isset($customizationSettings['title']) ? (string) $customizationSettings['title'] : 'Customize this product',
            'flat_fee' => isset($customizationSettings['flat_fee']) ? (float) $customizationSettings['flat_fee'] : 0,
            'is_required' => $normalizeBool($customizationSettings['is_required'] ?? false),
            'use_popup' => $normalizeBool($customizationSettings['use_popup'] ?? false),
            'popup_button_label' => isset($customizationSettings['popup_button_label']) ? (string) $customizationSettings['popup_button_label'] : '',
        ];
    }

    public function updateHomepageFlags(Request $request, Product $product): JsonResponse
    {
        $request->validate([
            'is_featured' => 'sometimes|boolean',
            'is_special_offer' => 'sometimes|boolean',
            'is_on_sale' => 'sometimes|boolean',
            'is_top_rated' => 'sometimes|boolean',
            'offer_price' => 'nullable|numeric|min:0',
        ]);

        $isSpecial = $request->has('is_special_offer')
            ? $request->boolean('is_special_offer')
            : (bool) $product->is_special_offer;

        $this->guardSpecialOfferLimit($isSpecial, $product->id);

        $offerPrice = $request->has('offer_price')
            ? ($request->filled('offer_price') ? (float) $request->input('offer_price') : null)
            : $product->offer_price;

        try {
            $product->update([
                'is_featured' => $request->has('is_featured') ? $request->boolean('is_featured') : $product->is_featured,
                'is_special_offer' => $isSpecial,
                'is_on_sale' => $request->has('is_on_sale') ? $request->boolean('is_on_sale') : $product->is_on_sale,
                'is_top_rated' => $request->has('is_top_rated') ? $request->boolean('is_top_rated') : $product->is_top_rated,
                'offer_price' => $offerPrice,
            ]);
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'is_special_offer')
                || str_contains($e->getMessage(), 'is_on_sale')
                || str_contains($e->getMessage(), 'is_top_rated')
                || str_contains($e->getMessage(), 'offer_price')) {
                return response()->json([
                    'message' => 'Database needs an update. Redeploy the backend or run: php artisan migrate --force',
                ], 503);
            }

            throw $e;
        }

        return response()->json([
            'ok' => true,
            'product' => [
                'id' => $product->id,
                'is_featured' => $product->is_featured,
                'is_special_offer' => $product->is_special_offer,
                'is_on_sale' => $product->is_on_sale,
                'is_top_rated' => $product->is_top_rated,
                'offer_price' => $product->offer_price,
            ],
        ]);
    }

    private function guardSpecialOfferLimit(bool $enabling, ?int $exceptProductId = null): void
    {
        if (! $enabling) {
            return;
        }

        $query = Product::query()->where('is_special_offer', true);
        if ($exceptProductId) {
            $query->where('id', '!=', $exceptProductId);
        }

        if ($query->count() >= 2) {
            throw ValidationException::withMessages([
                'is_special_offer' => ['Only 2 products can show in Special Offer on the home page. Untick another product first.'],
            ]);
        }
    }
}
