@extends('layouts.admin')

@section('title', 'Edit Product: ' . $product->name)

@section('content')
<div x-data="productForm()" class="pb-20">
    <div class="flex items-center justify-between gap-3 mb-6">
        <div class="flex items-center gap-3">
            <a href="{{ route('admin.products.index') }}" class="text-gray-500 hover:text-gray-800"><i class="bi bi-arrow-left"></i></a>
            <h1 class="text-2xl font-bold text-gray-900">Edit Product: {{ $product->name }}</h1>
        </div>
        <div class="flex gap-2">
            <a href="{{ rtrim(config('app.frontend_url', 'https://printworks.lk'), '/') . '/product/' . $product->slug }}" target="_blank" class="px-4 py-2 border border-gray-300 rounded-lg text-sm font-medium hover:bg-gray-50 transition flex items-center gap-2">
                <i class="bi bi-box-arrow-up-right"></i> View
            </a>
            <button type="button" @click="$refs.mainForm.submit()" class="px-4 py-2 bg-brand-red text-white rounded-lg text-sm font-medium hover:bg-red-dark transition flex items-center gap-2">
                <i class="bi bi-save"></i> Save Changes
            </button>
        </div>
    </div>

    @if($errors->any())
        <div class="bg-red-50 text-red-600 p-4 rounded-lg mb-6 text-sm border border-red-100">
            <div class="font-medium mb-1">Please fix the following errors:</div>
            <ul class="list-disc pl-5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Standalone delete form (must not be nested inside the update form). Button uses form="..." to submit this. --}}
    <form id="admin-delete-product-form" method="POST" action="{{ route('admin.products.destroy', $product) }}" class="hidden" aria-hidden="true">
        @csrf
        @method('DELETE')
    </form>

    <form x-ref="mainForm" action="{{ route('admin.products.update', $product) }}" method="POST" enctype="multipart/form-data" class="flex flex-col lg:flex-row gap-6">
        @csrf
        @method('PUT')
        <input type="hidden" name="attributes_config" :value="JSON.stringify(attributes)">
        
        <!-- MAIN CONTENT: LEFT COLUMN -->
        <div class="flex-1 space-y-6">
            
            <!-- Basic Title & Description -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Product Title *</label>
                    <input type="text" name="name" x-model="title" @input="generateSlug" required
                           class="w-full border border-gray-200 rounded-lg px-3 py-2 focus:border-brand-red outline-none text-lg">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Slug (URL)</label>
                    <div class="flex items-center bg-gray-50 border border-gray-200 rounded-lg px-3 p-1">
                        <span class="text-gray-400 text-sm mr-1">{{ url('/') }}/product/</span>
                        <input type="text" name="slug" x-model="slug" class="bg-transparent border-none outline-none w-full text-sm font-mono text-gray-700">
                    </div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Short Description</label>
                    <textarea name="short_description" rows="3" x-model="shortDesc"
                              class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:border-brand-red outline-none mb-1"></textarea>
                    <div class="text-xs text-right text-gray-400" x-text="shortDesc ? shortDesc.length + ' / 500' : '0 / 500'"></div>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Full Description</label>
                    <textarea name="description" rows="8"
                              class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:border-brand-red outline-none">{{ old('description', $product->description) }}</textarea>
                </div>
            </div>

            <!-- PRODUCT DATA TABS (WooCommerce Style) -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-hidden">
                <div class="bg-gray-50 border-b border-gray-100 p-3 flex flex-wrap items-center gap-4">
                    <span class="font-semibold text-gray-800 ml-2">Product Data —</span>
                    <select name="product_type" x-model="productType" class="border border-gray-200 rounded-md px-2 py-1 text-sm bg-white font-medium focus:border-brand-red outline-none">
                        <option value="simple">Simple product</option>
                        <option value="variable">Variable product</option>
                        <option value="digital">Digital product</option>
                        <option value="external">External / Affiliate product</option>
                    </select>
                    
                    <div class="flex items-center gap-3 ml-auto mr-2 text-sm">
                        <label class="flex items-center gap-1.5 cursor-pointer text-gray-600">
                            <input type="checkbox" name="is_virtual" value="1" x-model="isVirtual" class="rounded border-gray-300 text-brand-red focus:ring-brand-red"> Virtual
                        </label>
                        <label class="flex items-center gap-1.5 cursor-pointer text-gray-600">
                            <input type="checkbox" name="is_downloadable" value="1" x-model="isDownloadable" class="rounded border-gray-300 text-brand-red focus:ring-brand-red"> Downloadable
                        </label>
                    </div>
                </div>

                <div class="flex flex-col md:flex-row min-h-[400px]">
                    <!-- Tabs Nav -->
                    <div class="w-full md:w-48 bg-gray-50 border-r border-gray-100 flex flex-col pt-2">
                        <button type="button" @click="tab = 'general'" :class="tab === 'general' ? 'bg-white border-l-2 border-brand-red text-gray-900 font-medium' : 'text-gray-600 hover:bg-gray-100 border-l-2 border-transparent'" class="px-4 py-3 text-sm text-left transition">
                            <i class="bi bi-wrench-adjustable me-2 opacity-70"></i> General
                        </button>
                        <button type="button" @click="tab = 'inventory'" :class="tab === 'inventory' ? 'bg-white border-l-2 border-brand-red text-gray-900 font-medium' : 'text-gray-600 hover:bg-gray-100 border-l-2 border-transparent'" class="px-4 py-3 text-sm text-left transition">
                            <i class="bi bi-box-seam me-2 opacity-70"></i> Inventory
                        </button>
                        <button type="button" @click="tab = 'shipping'" x-show="!isVirtual" :class="tab === 'shipping' ? 'bg-white border-l-2 border-brand-red text-gray-900 font-medium' : 'text-gray-600 hover:bg-gray-100 border-l-2 border-transparent'" class="px-4 py-3 text-sm text-left transition">
                            <i class="bi bi-truck me-2 opacity-70"></i> Shipping
                        </button>
                        <button type="button" @click="tab = 'linked'" :class="tab === 'linked' ? 'bg-white border-l-2 border-brand-red text-gray-900 font-medium' : 'text-gray-600 hover:bg-gray-100 border-l-2 border-transparent'" class="px-4 py-3 text-sm text-left transition">
                            <i class="bi bi-link-45deg me-2 opacity-70"></i> Linked Products
                        </button>
                        <button type="button" @click="tab = 'attributes'" :class="tab === 'attributes' ? 'bg-white border-l-2 border-brand-red text-gray-900 font-medium' : 'text-gray-600 hover:bg-gray-100 border-l-2 border-transparent'" class="px-4 py-3 text-sm text-left transition">
                            <i class="bi bi-tag me-2 opacity-70"></i> Attributes
                        </button>
                        <button type="button" @click="tab = 'variations'" x-show="productType === 'variable'" :class="tab === 'variations' ? 'bg-white border-l-2 border-brand-red text-gray-900 font-medium' : 'text-gray-600 hover:bg-gray-100 border-l-2 border-transparent'" class="px-4 py-3 text-sm text-left transition">
                            <i class="bi bi-layers me-2 opacity-70"></i> Variations
                        </button>
                        <button type="button" @click="tab = 'tier_pricing'" :class="tab === 'tier_pricing' ? 'bg-white border-l-2 border-brand-red text-gray-900 font-medium' : 'text-gray-600 hover:bg-gray-100 border-l-2 border-transparent'" class="px-4 py-3 text-sm text-left transition">
                            <i class="bi bi-tags me-2 opacity-70"></i> Tier Pricing
                        </button>
                        <button type="button" @click="tab = 'page_settings'" :class="tab === 'page_settings' ? 'bg-white border-l-2 border-brand-red text-gray-900 font-medium' : 'text-gray-600 hover:bg-gray-100 border-l-2 border-transparent'" class="px-4 py-3 text-sm text-left transition">
                            <i class="bi bi-layout-text-window me-2 opacity-70"></i> Page Layout
                        </button>
                        <button type="button" @click="tab = 'customizations'" :class="tab === 'customizations' ? 'bg-white border-l-2 border-brand-red text-gray-900 font-medium' : 'text-gray-600 hover:bg-gray-100 border-l-2 border-transparent'" class="px-4 py-3 text-sm text-left transition">
                            <i class="bi bi-magic me-2 opacity-70"></i> Customizations
                        </button>
                        <button type="button" @click="tab = 'additional_services'" :class="tab === 'additional_services' ? 'bg-white border-l-2 border-brand-red text-gray-900 font-medium' : 'text-gray-600 hover:bg-gray-100 border-l-2 border-transparent'" class="px-4 py-3 text-sm text-left transition">
                            <i class="bi bi-plus-circle me-2 opacity-70"></i> Additional Services
                        </button>
                        <button type="button" @click="tab = 'advanced'" :class="tab === 'advanced' ? 'bg-white border-l-2 border-brand-red text-gray-900 font-medium' : 'text-gray-600 hover:bg-gray-100 border-l-2 border-transparent'" class="px-4 py-3 text-sm text-left transition">
                            <i class="bi bi-gear me-2 opacity-70"></i> Advanced
                        </button>
                    </div>

                    <!-- Tab Contents -->
                    <div class="flex-1 p-5 lg:p-6 bg-white space-y-5">
                        
                        <!-- GENERAL TAB -->
                        <div x-show="tab === 'general'" x-transition.opacity>
                            <div class="space-y-4 max-w-lg">
                                <label class="flex items-center gap-2 text-sm font-medium text-gray-700">
                                    <input type="hidden" name="price_on_request" value="0">
                                    <input type="checkbox" name="price_on_request" value="1" @checked(old('price_on_request', $product->price_on_request)) class="rounded border-gray-300 text-brand-red focus:ring-brand-red">
                                    Price on request
                                </label>
                                <p class="text-xs text-gray-500">Hide storefront prices and let customers request a quote. Saved prices can be used again when this is off.</p>
                                <div class="flex items-center gap-4">
                                    <label class="w-1/3 text-sm text-gray-600 font-medium">Regular price (Rs.)</label>
                                    <input type="number" name="price" step="0.01" x-model.number="price" class="w-2/3 border border-gray-200 rounded-md px-3 py-1.5 focus:border-brand-red outline-none">
                                </div>
                                <div class="flex items-center gap-4">
                                    <label class="w-1/3 text-sm text-gray-600 font-medium">Sale price (Rs.)</label>
                                    <input type="number" name="sale_price" step="0.01" x-model.number="salePrice" class="w-2/3 border border-gray-200 rounded-md px-3 py-1.5 focus:border-brand-red outline-none">
                                </div>
                                <hr class="border-gray-100 !my-6">
                                <div class="flex items-center gap-4">
                                    <label class="w-1/3 text-sm text-gray-600 font-medium text-emerald-600">Cost price (Rs.)</label>
                                    <input type="number" name="cost_price" step="0.01" x-model.number="costPrice" class="w-2/3 border border-emerald-200 rounded-md px-3 py-1.5 focus:border-emerald-500 outline-none">
                                </div>
                                <div class="flex items-center gap-4" x-show="price > 0 && costPrice > 0">
                                    <div class="w-1/3 text-sm text-gray-500 text-right pr-4">Profit Margin</div>
                                    <div class="w-2/3">
                                        <span class="inline-block px-2 py-0.5 bg-emerald-50 text-emerald-700 text-xs font-bold rounded" x-text="calculateMargin() + '%'"></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- INVENTORY TAB -->
                        <div x-show="tab === 'inventory'" style="display: none;" x-transition.opacity>
                            <div class="space-y-4 max-w-lg">
                                <div class="flex items-center gap-4">
                                    <label class="w-1/3 text-sm text-gray-600 font-medium">SKU</label>
                                    <input type="text" name="sku" value="{{ old('sku', $product->sku) }}" class="w-2/3 border border-gray-200 rounded-md px-3 py-1.5 font-mono text-sm focus:border-brand-red outline-none">
                                </div>
                                <div class="flex items-center gap-4">
                                    <label class="w-1/3 text-sm text-gray-600 font-medium">Track stock quantity</label>
                                    <div class="w-2/3 flex items-center">
                                        <input type="checkbox" name="manage_stock" value="1" x-model="manageStock" class="rounded border-gray-300 text-brand-red focus:ring-brand-red">
                                    </div>
                                </div>
                                <div class="flex items-center gap-4" x-show="manageStock">
                                    <label class="w-1/3 text-sm text-gray-600 font-medium">Quantity</label>
                                    <input type="number" name="stock_quantity" value="{{ old('stock_quantity', $product->stock_quantity) }}" class="w-2/3 border border-gray-200 rounded-md px-3 py-1.5 focus:border-brand-red outline-none" min="0">
                                </div>
                                <div class="flex items-center gap-4" x-show="manageStock">
                                    <label class="w-1/3 text-sm text-gray-600 font-medium">Low stock threshold</label>
                                    <input type="number" name="low_stock_threshold" value="{{ old('low_stock_threshold', $product->low_stock_threshold ?? 2) }}" class="w-2/3 border border-gray-200 rounded-md px-3 py-1.5 focus:border-brand-red outline-none" min="0">
                                </div>
                                <div class="flex items-center gap-4" x-show="!manageStock">
                                    <label class="w-1/3 text-sm text-gray-600 font-medium">Stock status</label>
                                    <select name="stock_status" class="w-2/3 border border-gray-200 rounded-md px-3 py-1.5 focus:border-brand-red outline-none">
                                        <option value="instock" {{ old('stock_status', $product->stock_status) === 'instock' ? 'selected' : '' }}>In stock</option>
                                        <option value="outofstock" {{ old('stock_status', $product->stock_status) === 'outofstock' ? 'selected' : '' }}>Out of stock</option>
                                        <option value="onbackorder" {{ old('stock_status', $product->stock_status) === 'onbackorder' ? 'selected' : '' }}>On backorder</option>
                                        <option value="preorder" {{ old('stock_status', $product->stock_status) === 'preorder' ? 'selected' : '' }}>Pre-order</option>
                                    </select>
                                </div>
                                <hr class="border-gray-100 !my-2">
                                <div class="flex items-center gap-4">
                                    <label class="w-1/3 text-sm text-gray-600 font-medium">Minimum order qty</label>
                                    <div class="w-2/3">
                                        <input type="number" name="min_purchase" min="1" value="{{ old('min_purchase', $product->min_purchase ?? 1) }}" class="w-full border border-gray-200 rounded-md px-3 py-1.5 focus:border-brand-red outline-none" placeholder="e.g. 10">
                                        <p class="mt-1 text-[11px] text-gray-400">Customer cannot order fewer than this quantity on the product page.</p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-4">
                                    <label class="w-1/3 text-sm text-gray-600 font-medium">Maximum order qty</label>
                                    <div class="w-2/3">
                                        <input type="number" name="max_purchase" min="1" value="{{ old('max_purchase', $product->max_purchase) }}" class="w-full border border-gray-200 rounded-md px-3 py-1.5 focus:border-brand-red outline-none" placeholder="Optional">
                                        <p class="mt-1 text-[11px] text-gray-400">Leave empty for no maximum.</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- SHIPPING TAB -->
                        <div x-show="tab === 'shipping'" style="display: none;" x-transition.opacity>
                            <div class="space-y-4 max-w-lg">
                                <div class="flex items-center gap-4">
                                    <label class="w-1/3 text-sm text-gray-600 font-medium">Weight (kg)</label>
                                    <input type="number" step="0.001" name="weight" value="{{ old('weight', $product->weight) }}" class="w-2/3 border border-gray-200 rounded-md px-3 py-1.5 focus:border-brand-red outline-none">
                                </div>
                                <div class="flex items-start gap-4">
                                    <label class="w-1/3 text-sm text-gray-600 font-medium pt-1">Dimensions (cm) <br><span class="text-xs text-gray-400 font-normal">L x W x H</span></label>
                                    <div class="w-2/3 flex gap-2">
                                        <input type="number" step="0.1" name="length" value="{{ old('length', $product->length) }}" placeholder="Length" class="w-1/3 border border-gray-200 rounded-md px-2 py-1.5 text-sm focus:border-brand-red outline-none">
                                        <input type="number" step="0.1" name="width" value="{{ old('width', $product->width) }}" placeholder="Width" class="w-1/3 border border-gray-200 rounded-md px-2 py-1.5 text-sm focus:border-brand-red outline-none">
                                        <input type="number" step="0.1" name="height" value="{{ old('height', $product->height) }}" placeholder="Height" class="w-1/3 border border-gray-200 rounded-md px-2 py-1.5 text-sm focus:border-brand-red outline-none">
                                    </div>
                                </div>
                                <div class="flex items-center gap-4">
                                    <label class="w-1/3 text-sm text-gray-600 font-medium">Shipping class</label>
                                    <select name="shipping_class" class="w-2/3 border border-gray-200 rounded-md px-3 py-1.5 focus:border-brand-red outline-none">
                                        <option value="">No shipping class</option>
                                        <option value="bulky" {{ old('shipping_class', $product->shipping_class) === 'bulky' ? 'selected' : '' }}>Bulky</option>
                                        <option value="lightweight" {{ old('shipping_class', $product->shipping_class) === 'lightweight' ? 'selected' : '' }}>Lightweight</option>
                                    </select>
                                </div>
                                <div class="flex items-center gap-4 pt-4">
                                    <label class="w-1/3 text-sm text-gray-600"></label>
                                    <label class="w-2/3 flex items-center gap-2 cursor-pointer text-gray-700 text-sm">
                                        <input type="checkbox" name="is_fragile" value="1" {{ old('is_fragile', $product->is_fragile) ? 'checked' : '' }} class="rounded border-gray-300 text-brand-red focus:ring-brand-red"> 
                                        Fragile (Handle with care)
                                    </label>
                                </div>
                            </div>
                        </div>

                        {{-- Payment Methods restriction inside Shipping tab --}}
                        @php
                            $allPaymentMethods = \App\Models\PaymentMethod::orderBy('sort_order')->get();
                            $productPaymentIds = old('payment_method_ids', $product->paymentMethods->pluck('id')->toArray());
                        @endphp
                        @if($allPaymentMethods->isNotEmpty())
                        <div class="pt-4 border-t border-gray-100 mt-4">
                            <label class="block text-sm font-semibold text-gray-700 mb-2">
                                Allowed Payment Methods
                                <span class="text-xs font-normal text-gray-400 ml-1">(Leave all unchecked = allow all active methods)</span>
                            </label>
                            <div class="space-y-2">
                                @foreach($allPaymentMethods as $pm)
                                <label class="flex items-center gap-3 cursor-pointer py-1">
                                    <input type="checkbox" name="payment_method_ids[]" value="{{ $pm->id }}"
                                           {{ in_array($pm->id, $productPaymentIds) ? 'checked' : '' }}
                                           class="h-4 w-4 rounded border-gray-300 text-brand-red focus:ring-brand-red">
                                    <span class="text-sm text-gray-700">{{ $pm->name }}</span>
                                    <span class="text-xs rounded-full px-2 py-0.5 {{ $pm->type === 'online' ? 'bg-blue-100 text-blue-600' : 'bg-gray-100 text-gray-500' }}">{{ ucfirst($pm->type) }}</span>
                                </label>
                                @endforeach
                            </div>
                        </div>
                        @endif

                        <!-- LINKED PRODUCTS TAB -->
                        <div x-show="tab === 'linked'" style="display: none;" x-transition.opacity>
                            <div class="text-gray-500 text-sm text-center py-10 italic">
                                Search boxes for Upsells and Cross-sells will appear here in future updates.
                            </div>
                        </div>

                        <!-- ATTRIBUTES TAB -->
                        <div x-show="tab === 'attributes'" style="display: none;" x-transition.opacity>
                            <div class="space-y-4">
                                <div class="flex gap-2">
                                    <select x-model="newAttributeName" class="flex-1 border border-gray-200 rounded-md px-3 py-1.5 focus:border-brand-red outline-none text-sm">
                                        <option value="">Custom product attribute...</option>
                                        <option value="Size">Size</option>
                                        <option value="Color">Color</option>
                                        <option value="Material">Material</option>
                                    </select>
                                    <input type="text" x-show="!newAttributeName" x-model="customAttributeName" x-ref="customAttributeName" @keydown.enter.prevent="addAttribute" placeholder="Attribute name" class="w-48 border border-gray-200 rounded-md px-3 py-1.5 focus:border-brand-red outline-none text-sm">
                                    <button type="button" @click="addAttribute" class="px-4 py-1.5 bg-gray-100 text-gray-700 rounded-md text-sm font-medium hover:bg-gray-200 transition border border-gray-200">
                                        Add
                                    </button>
                                </div>
                                
                                <div class="space-y-3 mt-4">
                                    <template x-for="(attr, index) in attributes" :key="index">
                                        <div class="border border-gray-200 rounded-lg bg-gray-50/50 overflow-hidden">
                                            <div class="bg-gray-50 px-4 py-2 flex justify-between items-center border-b border-gray-200">
                                                <div class="font-medium text-sm text-gray-800" x-text="attr.name"></div>
                                                <button type="button" @click="removeAttribute(index)" class="text-red-500 hover:text-red-700 text-sm"><i class="bi bi-x-lg"></i></button>
                                            </div>
                                            <div class="p-4 bg-white flex flex-col md:flex-row gap-4">
                                                <div class="w-full md:w-1/3 space-y-2">
                                                    <label class="text-xs font-semibold uppercase text-gray-500">Name</label>
                                                    <input type="text" x-model="attr.name" class="w-full border border-gray-200 rounded px-2 py-1 text-sm focus:border-brand-red outline-none font-bold">
                                                    <div class="flex items-center gap-2 pt-2">
                                                        <input type="checkbox" x-model="attr.used_for_variations" :id="'var_toggle_'+index" class="rounded text-brand-red border-gray-300 focus:ring-brand-red">
                                                        <label :for="'var_toggle_'+index" class="text-xs text-gray-600 cursor-pointer">Used for variations</label>
                                                    </div>
                                                </div>
                                                <div class="w-full md:w-2/3 space-y-2">
                                                    <label class="text-xs font-semibold uppercase text-gray-500">Value(s) <span class="text-gray-400 normal-case ml-1">Separate by pipe (|)</span></label>
                                                    <textarea x-model="attr.valuesStr" rows="2" class="w-full border border-gray-200 rounded px-2 py-1.5 text-sm focus:border-brand-red outline-none" placeholder="e.g. Small | Medium | Large"></textarea>
                                                </div>
                                            </div>
                                            <!-- Option photos: the product page jumps to this photo when the value is chosen -->
                                            <div x-show="attr.used_for_variations && attributeValues(attr).length > 0" class="border-t border-gray-100 bg-white px-4 pb-4 pt-3">
                                                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                                    <div>
                                                        <p class="text-xs font-semibold uppercase text-gray-500"><i class="bi bi-images text-brand-red"></i> Option photos <span class="font-normal normal-case text-gray-400">(optional)</span></p>
                                                        <p class="text-xs text-gray-400">Pick the photo the product page shows when a customer chooses each value. A variation's own "Image (override)" still wins.</p>
                                                    </div>
                                                    <div class="flex gap-2" x-show="photoChoices.length > 0">
                                                        <button type="button" @click="matchPhotosInOrder(attr)" class="rounded-md border border-gray-200 bg-gray-50 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-100">Match in order</button>
                                                        <button type="button" @click="attr.option_images = {}" class="rounded-md border border-gray-200 px-2.5 py-1 text-xs font-medium text-gray-500 hover:bg-gray-50">Clear</button>
                                                    </div>
                                                </div>
                                                <p x-show="photoChoices.length === 0" class="text-xs text-gray-500">Upload the product's photos and save first, then choose a photo for each value here.</p>
                                                <div x-show="photoChoices.length > 0" class="space-y-2">
                                                    <template x-for="value in attributeValues(attr)" :key="value">
                                                        <div class="flex flex-col gap-1.5 rounded-md border border-gray-100 p-2 sm:flex-row sm:items-center">
                                                            <span class="w-full shrink-0 truncate text-xs font-medium text-gray-700 sm:w-56" x-text="value" :title="value"></span>
                                                            <div class="flex flex-wrap gap-1.5">
                                                                <button type="button" @click="setOptionPhoto(attr, value, null)" class="flex h-11 w-11 items-center justify-center rounded border-2 text-[10px] text-gray-400" :class="!(attr.option_images || {})[value] ? 'border-brand-red bg-red-50 text-brand-red' : 'border-gray-200 hover:border-gray-300'" title="No photo">None</button>
                                                                <template x-for="photo in photoChoices" :key="photo.key">
                                                                    <button type="button" @click="setOptionPhoto(attr, value, photo.key)" class="relative h-11 w-11 overflow-hidden rounded border-2 bg-gray-50" :class="(attr.option_images || {})[value] === photo.key ? 'border-brand-red ring-2 ring-brand-red/20' : 'border-gray-200 hover:border-gray-300'" :title="photo.label">
                                                                        <img :src="photo.url" class="h-full w-full object-cover" alt="">
                                                                    </button>
                                                                </template>
                                                            </div>
                                                        </div>
                                                    </template>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                    
                                    <div x-show="attributes.length === 0" class="text-center py-8 text-sm text-gray-400 border-2 border-dashed border-gray-200 rounded-lg">
                                        No attributes defined yet.
                                    </div>
                                    
                                    <div class="pt-2 text-right">
                                        <button type="button" @click="saveAttributes" class="px-4 py-2 bg-gray-800 text-white rounded-md text-sm font-medium hover:bg-gray-900 transition">Save attributes</button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- VARIATIONS TAB -->
                        <div x-show="tab === 'variations'" style="display: none;" x-transition.opacity>
                            <div class="space-y-4">
                                <div x-show="!variationsEnabled" class="bg-blue-50 text-blue-800 p-4 rounded-lg text-sm flex gap-3 border border-blue-100">
                                    <i class="bi bi-info-circle-fill text-blue-500 mt-0.5"></i>
                                    <div>Before you can add a variation you need to add some variation attributes on the <strong>Attributes</strong> tab.</div>
                                </div>
                                
                                <div x-show="variationsEnabled" class="flex justify-between items-center bg-gray-50 p-3 rounded-lg border border-gray-200">
                                    <select class="border border-gray-300 rounded px-2 py-1 text-sm bg-white" disabled>
                                        <option>Generate variations from all attributes</option>
                                    </select>
                                    <button type="button" @click="generateVariations" class="px-3 py-1.5 bg-gray-200 hover:bg-gray-300 text-sm font-medium rounded text-gray-700 transition" :disabled="isGeneratingVariations">
                                        <span x-show="!isGeneratingVariations">Generate</span>
                                        <span x-show="isGeneratingVariations">Loading...</span>
                                    </button>
                                </div>

                                <div class="space-y-3 mt-4">
                                    <template x-for="(variation, vIndex) in variations" :key="variation.temp_key || variation.id || ('idx-'+vIndex)">
                                        <div class="border border-gray-200 rounded-lg bg-white overflow-hidden shadow-sm" x-data="{ expanded: false }">
                                            <div class="flex items-center justify-between px-4 py-3 bg-gray-50 border-b border-gray-100 cursor-pointer" @click="expanded = !expanded">
                                                <div class="flex items-center gap-4">
                                                    <div class="w-8 h-8 rounded bg-gray-200 border border-gray-300 overflow-hidden shrink-0 flex items-center justify-center text-gray-400">
                                                        <i class="bi bi-image"></i>
                                                    </div>
                                                    <span class="font-bold text-gray-700 font-mono text-sm">
                                                        #<span x-text="variation.id ? variation.id : (vIndex + 1)"></span> &nbsp;&mdash;&nbsp; 
                                                        <template x-for="(v, k) in variation.attributes">
                                                            <span><span x-text="v"></span> </span>
                                                        </template>
                                                    </span>
                                                </div>
                                                <div class="flex items-center gap-3">
                                                    <span class="text-xs text-gray-400 font-mono" x-text="variation.price ? 'Rs.'+variation.price : ''"></span>
                                                    <i class="bi text-gray-400" :class="expanded ? 'bi-chevron-up' : 'bi-chevron-down'"></i>
                                                    <button type="button" @click.stop="removeVariation(vIndex)" class="text-red-400 hover:text-red-600 ml-2"><i class="bi bi-trash"></i></button>
                                                </div>
                                            </div>
                                            <div class="p-4 grid grid-cols-1 md:grid-cols-2 gap-4 bg-white" x-show="expanded" x-collapse>
                                                
                                                <!-- Variation Form Fields -->
                                                <input type="hidden" :name="`variations[${vIndex}][id]`" :value="variation.id" />
                                                <input type="hidden" :name="`variations[${vIndex}][sku]`" :value="variation.sku" />
                                                <input type="hidden" :name="`variations[${vIndex}][price]`" :value="variation.price" />
                                                <input type="hidden" :name="`variations[${vIndex}][sale_price]`" :value="variation.sale_price" />
                                                <input type="hidden" :name="`variations[${vIndex}][stock_quantity]`" :value="variation.stock_quantity" />
                                                <input type="hidden" :name="`variations[${vIndex}][stock_status]`" :value="variation.stock_status" />
                                                
                                                <!-- Serialize variation attributes so backend can store them -->
                                                <template x-for="(v, k) in variation.attributes">
                                                    <input type="hidden" :name="`variations[${vIndex}][attributes][${k}]`" :value="v" />
                                                </template>
                                                
                                                <div class="col-span-1 md:col-span-2 flex items-center gap-3 pb-2">
                                                    <label class="flex items-center gap-1.5 text-sm text-gray-600 cursor-pointer">
                                                        <input type="checkbox" checked class="rounded border-gray-300 text-brand-red focus:ring-brand-red"> Enabled
                                                    </label>
                                                </div>
                                                
                                                <div>
                                                    <label class="block text-xs text-gray-500 uppercase font-semibold mb-1">SKU</label>
                                                    <input type="text" x-model="variation.sku" class="w-full border border-gray-200 rounded px-2 py-1 text-sm font-mono focus:border-brand-red outline-none">
                                                </div>
                                                <div>
                                                    <label class="block text-xs text-gray-500 uppercase font-semibold mb-1">Stock Status</label>
                                                    <select x-model="variation.stock_status" class="w-full border border-gray-200 rounded px-2 py-1.5 text-sm focus:border-brand-red outline-none">
                                                        <option value="instock">In stock</option>
                                                        <option value="outofstock">Out of stock</option>
                                                        <option value="onbackorder">On backorder</option>
                                                    </select>
                                                </div>
                                                <div>
                                                    <label class="block text-xs text-gray-500 uppercase font-semibold mb-1">Regular Price</label>
                                                    <input type="number" step="0.01" x-model.number="variation.price" class="w-full border border-gray-200 rounded px-2 py-1 text-sm focus:border-brand-red outline-none">
                                                </div>
                                                <div>
                                                    <label class="block text-xs text-gray-500 uppercase font-semibold mb-1">Sale Price</label>
                                                    <input type="number" step="0.01" x-model.number="variation.sale_price" class="w-full border border-gray-200 rounded px-2 py-1 text-sm focus:border-brand-red outline-none">
                                                </div>
                                                <div>
                                                <!-- Image -->
                                                <div>
                                                    <label class="block text-xs text-gray-500 uppercase font-semibold mb-1">Image (override)</label>
                                                    <div x-show="variation.has_image" class="mb-2 relative inline-block">
                                                        <img :src="variation.image_url" class="w-16 h-16 rounded object-cover border border-gray-300">
                                                    </div>
                                                    <input type="file" :name="`variations[${vIndex}][image_file]`" accept="image/*" class="w-full text-xs text-gray-600 file:mr-2 file:py-1 file:px-2 file:rounded file:border-0 file:bg-gray-100 file:text-brand-red hover:file:bg-gray-200">
                                                </div>
                                                
                                                <!-- Variation Tier Pricing -->
                                                <div class="col-span-1 md:col-span-2 pt-2 border-t border-gray-100">
                                                    <label class="flex items-center gap-2 cursor-pointer text-gray-700 text-sm font-medium mb-3">
                                                        <input type="checkbox" value="1" :name="`variations[${vIndex}][enable_tier_pricing]`" x-model="variation.enable_tier_pricing" class="rounded border-gray-300 text-brand-red focus:ring-brand-red h-4 w-4">
                                                        Enable Variation Tier Pricing
                                                    </label>
                                                    
                                                    <template x-if="variation.enable_tier_pricing">
                                                        <div class="space-y-3 mb-2">
                                                            <template x-for="(tier, tIndex) in (variation.price_tiers || [])" :key="tIndex">
                                                                <div class="flex items-end gap-2 bg-gray-50 p-2 rounded border border-gray-200">
                                                                    <div class="w-1/4">
                                                                        <label class="block text-[10px] text-gray-500 uppercase font-bold mb-1">Min Qty</label>
                                                                        <input type="number" :name="`variations[${vIndex}][price_tiers][${tIndex}][min_qty]`" x-model.number="tier.min_qty" min="1" class="w-full border border-gray-200 rounded px-1.5 py-1 text-xs focus:border-brand-red outline-none">
                                                                    </div>
                                                                    <div class="w-1/4">
                                                                        <label class="block text-[10px] text-gray-500 uppercase font-bold mb-1">Max Qty</label>
                                                                        <input type="number" :name="`variations[${vIndex}][price_tiers][${tIndex}][max_qty]`" x-model.number="tier.max_qty" class="w-full border border-gray-200 rounded px-1.5 py-1 text-xs focus:border-brand-red outline-none">
                                                                    </div>
                                                                    <div class="w-1/4">
                                                                        <label class="block text-[10px] text-gray-500 uppercase font-bold mb-1">Price</label>
                                                                        <input type="number" :name="`variations[${vIndex}][price_tiers][${tIndex}][unit_price]`" x-model.number="tier.unit_price" step="0.01" class="w-full border border-gray-200 rounded px-1.5 py-1 text-xs focus:border-brand-red outline-none">
                                                                    </div>
                                                                    <div class="w-1/4 text-center pb-0.5">
                                                                        <button type="button" @click="variation.price_tiers.splice(tIndex, 1)" class="text-red-400 hover:text-red-600 text-sm"><i class="bi bi-trash"></i></button>
                                                                    </div>
                                                                </div>
                                                            </template>
                                                            <button type="button" @click="if(!variation.price_tiers) variation.price_tiers = []; variation.price_tiers.push({min_qty:'', max_qty:'', unit_price:''})" class="text-xs font-semibold text-brand-red">
                                                                + Add Variation Tier
                                                            </button>
                                                        </div>
                                                    </template>
                                                </div>
                                            </div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </div>

                        <!-- TIER PRICING TAB -->
                        <div x-show="tab === 'tier_pricing'" style="display: none;" x-transition.opacity>
                            <div class="space-y-4">
                                <label class="flex items-center gap-2 cursor-pointer text-gray-700 text-sm font-medium mb-4">
                                    <input type="checkbox" name="enable_tier_pricing" value="1" x-model="tierPricingEnabled" class="rounded border-gray-300 text-brand-red focus:ring-brand-red h-4 w-4">
                                    Enable Wholesale / Tier Pricing
                                </label>
                                
                                <div x-show="tierPricingEnabled" class="space-y-4">
                                    <template x-for="(tier, index) in priceTiers" :key="index">
                                        <div class="flex items-end gap-3 bg-gray-50 p-3 rounded-lg border border-gray-200">
                                            <div class="flex-1">
                                                <label class="block text-xs text-gray-500 uppercase font-semibold mb-1">Min Qty</label>
                                                <input type="number" :name="`price_tiers[${index}][min_qty]`" x-model.number="tier.min_qty" required min="1" class="w-full border border-gray-200 rounded px-2 py-1.5 text-sm focus:border-brand-red outline-none">
                                            </div>
                                            <div class="flex-1">
                                                <label class="block text-xs text-gray-500 uppercase font-semibold mb-1">Max Qty <span class="text-gray-400 normal-case">(optional)</span></label>
                                                <input type="number" :name="`price_tiers[${index}][max_qty]`" x-model.number="tier.max_qty" class="w-full border border-gray-200 rounded px-2 py-1.5 text-sm focus:border-brand-red outline-none">
                                            </div>
                                            <div class="flex-1">
                                                <label class="block text-xs text-gray-500 uppercase font-semibold mb-1">Price / Unit</label>
                                                <input type="number" :name="`price_tiers[${index}][unit_price]`" x-model.number="tier.unit_price" required step="0.01" class="w-full border border-gray-200 rounded px-2 py-1.5 text-sm focus:border-brand-red outline-none">
                                            </div>
                                            <div class="flex-1">
                                                <button type="button" @click="priceTiers.splice(index, 1)" class="w-full h-[34px] flex items-center justify-center text-red-500 hover:text-red-700 hover:bg-red-50 rounded border border-transparent transition">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </template>
                                    <button type="button" @click="priceTiers.push({ min_qty: '', max_qty: '', unit_price: '' })" class="text-brand-red hover:underline text-sm font-medium">
                                        <i class="bi bi-plus-circle"></i> Add Tier Rule
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- PAGE SETTINGS TAB -->
                        <div x-show="tab === 'page_settings'" style="display: none;" x-transition.opacity>
                            <div class="space-y-4">
                                <h3 class="font-semibold text-gray-800 border-b pb-2">Single Product Page Display Controls</h3>
                                <p class="text-sm text-gray-500 mb-4">Toggle these options to hide or show specific sections on the frontend product page.</p>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                    <template x-for="setting in [
                                        { key: 'hide_short_desc', label: 'Hide Short Description' },
                                        { key: 'hide_full_desc', label: 'Hide Full Description' },
                                        { key: 'hide_tier_pricing', label: 'Hide Tier Pricing Table' },
                                        { key: 'hide_stock', label: 'Hide Stock Status' },
                                        { key: 'hide_sku', label: 'Hide SKU' },
                                        { key: 'hide_categories', label: 'Hide Categories/Tags' },
                                        { key: 'hide_related', label: 'Hide Related Products' }
                                    ]">
                                        <label class="flex items-center gap-2 cursor-pointer text-gray-700 text-sm">
                                            <input type="hidden" :name="`page_settings[${setting.key}]`" value="0">
                                            <input type="checkbox" :name="`page_settings[${setting.key}]`" value="1" x-model="pageSettings[setting.key]" class="rounded border-gray-300 text-brand-red focus:ring-brand-red">
                                            <span x-text="setting.label"></span>
                                        </label>
                                    </template>
                                </div>

                                <div class="mt-6 pt-4 border-t border-gray-100">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Page Layout Style</label>
                                    <select name="page_settings[layout_style]" x-model="pageSettings.layout_style" class="w-full max-w-sm border border-gray-200 rounded-md px-3 py-1.5 focus:border-brand-red outline-none text-sm bg-white">
                                        <option value="default">Default</option>
                                        <option value="minimal">Minimal / Centered</option>
                                        <option value="woocommerce">Classic WooCommerce</option>
                                    </select>
                                </div>
                                
                                <div class="mt-4">
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Gallery Layout</label>
                                    <select name="page_settings[gallery_layout]" x-model="pageSettings.gallery_layout" class="w-full max-w-sm border border-gray-200 rounded-md px-3 py-1.5 focus:border-brand-red outline-none text-sm bg-white">
                                        <option value="vertical">Vertical Thumbnails (Left)</option>
                                        <option value="horizontal">Horizontal Thumbnails (Bottom)</option>
                                        <option value="slider">Full Slider</option>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- CUSTOMIZATIONS TAB -->
                        <div x-show="tab === 'customizations'" style="display: none;" x-transition.opacity>
                            <div class="space-y-6">
                                
                                <!-- Global Customization Toggles -->
                                <div class="bg-gray-50 border border-gray-200 p-4 rounded-lg">
                                    <div class="flex items-center justify-between mb-4 pb-4 border-b border-gray-200">
                                        <div>
                                            <h3 class="font-semibold text-gray-800">Enable Product Customization</h3>
                                            <p class="text-xs text-gray-500">Allow customers to submit prints, text, and other bespoke details during checkout.</p>
                                        </div>
                                        <label class="relative inline-flex items-center cursor-pointer" @click.prevent="custSettings.enabled = !custSettings.enabled">
                                            <input type="hidden" name="customization_settings[enabled]" :value="custSettings.enabled ? 1 : 0">
                                            <div class="w-11 h-6 rounded-full transition-colors duration-200" :class="custSettings.enabled ? 'bg-brand-red' : 'bg-gray-300'">
                                                <div class="w-5 h-5 bg-white rounded-full shadow mt-0.5 transition-transform duration-200" :class="custSettings.enabled ? 'translate-x-5 ml-0.5' : 'ml-0.5'"></div>
                                            </div>
                                        </label>
                                    </div>

                                    <div x-show="custSettings.enabled" class="space-y-4" x-transition>
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <div>
                                                <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Section Title on Product Page</label>
                                                <input type="text" name="customization_settings[title]" x-model="custSettings.title" class="w-full border border-gray-200 rounded px-3 py-1.5 text-sm focus:border-brand-red outline-none bg-white" placeholder="e.g. Customize your product">
                                            </div>
                                            <div>
                                                <label class="block text-xs font-semibold text-gray-500 uppercase mb-1">Flat Added Fee (Rs.)</label>
                                                <input type="number" step="0.01" name="customization_settings[flat_fee]" x-model.number="custSettings.flat_fee" class="w-full border border-gray-200 rounded px-3 py-1.5 text-sm focus:border-brand-red outline-none bg-white" min="0">
                                            </div>
                                        </div>
                                        
                                        <div class="flex items-center gap-4">
                                            <label class="flex items-center gap-2 cursor-pointer text-gray-700 text-sm" @click.prevent="custSettings.is_required = !custSettings.is_required">
                                                <input type="hidden" name="customization_settings[is_required]" :value="custSettings.is_required ? 1 : 0">
                                                <div class="w-4 h-4 rounded border-2 flex items-center justify-center transition-colors" :class="custSettings.is_required ? 'bg-brand-red border-brand-red' : 'bg-white border-gray-300'">
                                                    <svg x-show="custSettings.is_required" class="w-2.5 h-2.5 text-white" fill="none" viewBox="0 0 10 10"><path d="M1 5l3 3 5-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                                </div>
                                                Customers MUST customize this before buying
                                            </label>
                                        </div>

                                        <div class="border-t border-gray-200 pt-4 mt-2 space-y-3">
                                            <label class="flex items-start gap-3 cursor-pointer text-gray-700 text-sm" @click.prevent="custSettings.use_popup = !custSettings.use_popup">
                                                <input type="hidden" name="customization_settings[use_popup]" :value="custSettings.use_popup ? 1 : 0">
                                                <div class="mt-0.5 w-4 h-4 rounded border-2 flex items-center justify-center shrink-0 transition-colors" :class="custSettings.use_popup ? 'bg-brand-red border-brand-red' : 'bg-white border-gray-300'">
                                                    <svg x-show="custSettings.use_popup" class="w-2.5 h-2.5 text-white" fill="none" viewBox="0 0 10 10"><path d="M1 5l3 3 5-5" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                                </div>
                                                <span>
                                                    <span class="font-semibold block text-gray-800">Open customization in a popup</span>
                                                    <span class="text-xs text-gray-500 leading-snug block mt-0.5">Product page eke form eka button eken open wenawa. Section title popup eke heading. Flat fee total price eka athulata add wenawa.</span>
                                                </span>
                                            </label>
                                            <div x-show="custSettings.use_popup" x-transition class="pl-7 space-y-1">
                                                <label class="block text-xs font-semibold text-gray-500 uppercase">Popup button label (optional)</label>
                                                <input type="text" name="customization_settings[popup_button_label]" x-model="custSettings.popup_button_label" class="w-full max-w-md border border-gray-200 rounded px-3 py-1.5 text-sm focus:border-brand-red outline-none bg-white" placeholder="e.g. Add artwork & details — +Rs. 500">
                                                <p class="text-[11px] text-gray-400">Empty nam &quot;Section title&quot; eken button text use wenawa.</p>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <!-- Repeated Form Builder UI -->
                                <div x-show="custSettings.enabled" x-transition>
                                    <h3 class="font-semibold text-gray-800 mb-2 border-b pb-2">Customization Form Builder</h3>
                                    <p class="text-xs text-gray-500 mb-4">Define the fields you want the customer to fill out (e.g. "Upload Logo", "Front Text").</p>

                                    <div class="space-y-3">
                                        <template x-for="(field, index) in custFields" :key="index">
                                            <div class="flex flex-col gap-2 bg-white border border-gray-200 p-3 rounded-lg shadow-sm">
                                                <div class="flex justify-between items-center mb-2">
                                                    <span class="font-bold text-sm text-gray-700" x-text="'Field #' + (index + 1)"></span>
                                                    <button type="button" @click="custFields.splice(index, 1)" class="text-red-400 hover:text-red-600 text-xs font-semibold"><i class="bi bi-trash"></i> Remove</button>
                                                </div>
                                                <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                                                    <div class="md:col-span-2">
                                                        <label class="block text-[10px] uppercase font-bold text-gray-500 mb-1">Field Name / Prompt</label>
                                                        <input type="text" :name="`customization_fields[${index}][label]`" x-model="field.label" required class="w-full border border-gray-200 rounded px-2 py-1.5 text-sm focus:border-brand-red outline-none bg-gray-50 focus:bg-white">
                                                    </div>
                                                    <div>
                                                        <label class="block text-[10px] uppercase font-bold text-gray-500 mb-1">Input Type</label>
                                                        <select :name="`customization_fields[${index}][type]`" x-model="field.type" required class="w-full border border-gray-200 rounded px-2 py-1.5 text-sm focus:border-brand-red outline-none bg-gray-50 focus:bg-white">
                                                            <option value="text">Short Text</option>
                                                            <option value="textarea">Long Text / Paragraph</option>
                                                            <option value="select">Dropdown Options</option>
                                                            <option value="radio">Radio Buttons</option>
                                                            <option value="file">File/Image Upload</option>
                                                            <option value="number">Number</option>
                                                        </select>
                                                    </div>
                                                    <div class="flex items-end pb-2">
                                                        <label class="flex items-center gap-1.5 cursor-pointer text-sm text-gray-700">
                                                            <input type="hidden" :name="`customization_fields[${index}][is_required]`" value="0">
                                                            <input type="checkbox" :name="`customization_fields[${index}][is_required]`" value="1" x-model="field.is_required" class="rounded border-gray-300 text-brand-red focus:ring-brand-red"> Required?
                                                        </label>
                                                    </div>
                                                </div>

                                                <!-- Type Specific Options -->
                                                <div x-show="['select', 'radio'].includes(field.type)" class="bg-blue-50/50 p-2 rounded border border-blue-100 mt-2">
                                                    <label class="block text-[10px] uppercase font-bold text-gray-500 mb-1">Choice Options (comma separated)</label>
                                                    <input type="text" :name="`customization_fields[${index}][options]`" x-model="field.options" class="w-full border border-gray-200 rounded px-2 py-1.5 text-sm focus:border-brand-red outline-none bg-white" placeholder="e.g. Red, Blue, Green">
                                                </div>
                                                
                                                <div x-show="field.type === 'file'" class="bg-gray-50 p-2 rounded border border-gray-100 mt-2">
                                                    <label class="block text-[10px] uppercase font-bold text-gray-500 mb-1">Accepted File Extensions (comma separated)</label>
                                                    <input type="text" :name="`customization_fields[${index}][accepted_extensions]`" x-model="field.accepted_extensions" class="w-full border border-gray-200 rounded px-2 py-1.5 text-sm focus:border-brand-red outline-none bg-white" placeholder="e.g. .png, .jpg, .pdf, .ai">
                                                </div>
                                            </div>
                                        </template>

                                        <button type="button" @click="custFields.push({ label: '', type: 'text', is_required: false, options: '', accepted_extensions: '' })" class="w-full border-2 border-dashed border-gray-300 text-gray-500 hover:text-brand-red hover:border-brand-red rounded-lg py-3 text-sm font-semibold transition bg-gray-50 hover:bg-white text-center">
                                            + Add Customization Field
                                        </button>
                                    </div>
                                </div>

                            </div>
                        </div>

                        <!-- ADDITIONAL SERVICES TAB -->
                        <div x-show="tab === 'additional_services'" style="display: none;" x-transition.opacity>
                            @include('admin.products.partials.additional-services-tab')
                        </div>

                        <!-- ADVANCED TAB -->
                        <div x-show="tab === 'advanced'" style="display: none;" x-transition.opacity>
                            <div class="space-y-4 max-w-lg">
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">Purchase note</label>
                                    <textarea name="purchase_note" rows="2" class="w-full border border-gray-200 rounded-md px-3 py-2 text-sm focus:border-brand-red outline-none">{{ old('purchase_note', $product->purchase_note) }}</textarea>
                                </div>
                                <div class="flex items-center gap-4">
                                    <label class="w-1/3 text-sm text-gray-600 font-medium">Menu order</label>
                                    <input type="number" name="sort_order" value="{{ old('sort_order', $product->sort_order) }}" class="w-2/3 border border-gray-200 rounded-md px-3 py-1.5 focus:border-brand-red outline-none">
                                </div>
                                <div class="pt-2">
                                    <label class="flex items-center gap-2 cursor-pointer text-gray-700 text-sm font-medium">
                                        <input type="checkbox" name="enable_reviews" value="1" {{ old('enable_reviews', $product->enable_reviews) ? 'checked' : '' }} class="rounded border-gray-300 text-brand-red focus:ring-brand-red h-4 w-4">
                                        Enable reviews
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            @include('admin.products.partials.faqs', ['savedFaqs' => $product->faqs ?? []])

            <!-- SEO Settings Card -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
                <h2 class="font-semibold text-gray-800 flex items-center gap-2">
                    <i class="bi bi-google text-brand-red"></i> SEO Optimization
                </h2>
                
                <!-- Google Snippet Preview -->
                <div class="p-4 bg-gray-50 rounded-lg border border-gray-200 font-sans">
                    <div class="text-xs text-gray-500 mb-2 truncate">{{ url('/') }} › product › <span x-text="slug || 'new-product'"></span></div>
                    <div class="text-xl text-blue-800 hover:underline cursor-pointer truncate" x-text="(seoTitle || title || 'Product Title') + ' - Print Works'"></div>
                    <div class="text-sm text-gray-600 mt-1 line-clamp-2" x-text="seoDesc || shortDesc || 'No meta description provided. Google will try to automatically extract content from the page.'"></div>
                </div>

                <div class="grid grid-cols-1 gap-4">
                    <div>
                        <div class="flex justify-between items-end mb-1">
                            <label class="block text-sm font-medium text-gray-700">SEO Title</label>
                            <span class="text-xs" :class="seoTitle && seoTitle.length > 60 ? 'text-red-500' : 'text-gray-400'" x-text="seoTitle ? seoTitle.length + ' / 60' : '0 / 60'"></span>
                        </div>
                        <input type="text" name="seo_title" x-model="seoTitle" maxlength="60"
                               class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:border-brand-red outline-none">
                    </div>
                    <div>
                        <div class="flex justify-between items-end mb-1">
                            <label class="block text-sm font-medium text-gray-700">Meta Description</label>
                            <span class="text-xs" :class="seoDesc && seoDesc.length > 160 ? 'text-red-500' : 'text-gray-400'" x-text="seoDesc ? seoDesc.length + ' / 160' : '0 / 160'"></span>
                        </div>
                        <textarea name="seo_description" x-model="seoDesc" rows="2" maxlength="160"
                               class="w-full border border-gray-200 rounded-lg px-3 py-2 text-sm focus:border-brand-red outline-none"></textarea>
                    </div>
                </div>
            </div>

        </div>

        <!-- RIGHT SIDEBAR -->
        <div class="w-full lg:w-80 shrink-0 space-y-6">
            
            <!-- Publish Setup -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-4">
                <h2 class="font-semibold text-gray-800 pb-2 border-b border-gray-100">Update</h2>
                
                <div class="space-y-3 text-sm text-gray-700">
                    <div class="flex justify-between items-center">
                        <div><i class="bi bi-key me-2 text-gray-400"></i> Status:</div>
                        <select name="status" class="border border-gray-200 rounded px-2 py-1 outline-none focus:border-brand-red font-medium">
                            <option value="published" {{ $product->status === 'published' ? 'selected' : '' }}>Published</option>
                            <option value="draft" {{ $product->status === 'draft' ? 'selected' : '' }}>Draft</option>
                            <option value="private" {{ $product->status === 'private' ? 'selected' : '' }}>Private</option>
                        </select>
                    </div>
                    <div class="flex justify-between items-center">
                        <div><i class="bi bi-eye me-2 text-gray-400"></i> Visibility:</div>
                        <select name="visibility" class="border border-gray-200 rounded px-2 py-1 outline-none focus:border-brand-red font-medium">
                            <option value="shop_search" {{ $product->visibility === 'shop_search' ? 'selected' : '' }}>Catalog & Search</option>
                            <option value="shop_only" {{ $product->visibility === 'shop_only' ? 'selected' : '' }}>Catalog only</option>
                            <option value="search_only" {{ $product->visibility === 'search_only' ? 'selected' : '' }}>Search only</option>
                            <option value="hidden" {{ $product->visibility === 'hidden' ? 'selected' : '' }}>Hidden</option>
                        </select>
                    </div>
                    
                    <div class="flex items-center justify-between pt-2">
                        <label class="cursor-pointer flex items-center gap-2">
                            <input type="checkbox" name="is_active" value="1" {{ $product->is_active ? 'checked' : '' }} class="text-brand-red border-gray-300 rounded focus:ring-brand-red">
                            Active
                        </label>
                        <button type="submit"
                            form="admin-delete-product-form"
                            onclick="return confirm('Delete this product?')"
                            class="text-red-500 hover:text-red-700 uppercase font-bold text-xs bg-transparent border-0 cursor-pointer p-0">
                            Delete
                        </button>
                    </div>
                </div>

                <div class="pt-2 border-t border-gray-100">
                    <button type="button" @click="$refs.mainForm.submit()" class="w-full py-2.5 bg-brand-red text-white text-sm font-semibold rounded-lg hover:bg-red-dark transition shadow-sm">
                        Update Product
                    </button>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3">
                <h2 class="font-semibold text-gray-800 pb-2 border-b border-gray-100 flex items-center gap-2">
                    <i class="bi bi-house-door text-brand-red"></i> Home page
                </h2>
                <p class="text-xs text-gray-500">Tick where this product should appear. Special Offer shows max 2 products in the left sidebar.</p>
                <label class="flex items-center gap-2 text-sm cursor-pointer">
                    <input type="checkbox" name="is_special_offer" value="1" {{ old('is_special_offer', $product->is_special_offer) ? 'checked' : '' }} class="rounded border-gray-300 text-brand-red focus:ring-brand-red">
                    Special Offer
                </label>
                <div class="flex items-center gap-2">
                    <label class="text-sm text-gray-600 shrink-0">Offer price (Rs.)</label>
                    <input type="number" name="offer_price" step="0.01" min="0"
                           value="{{ old('offer_price', $product->offer_price) }}"
                           placeholder="Sidebar price"
                           class="flex-1 border border-gray-200 rounded-md px-2 py-1.5 text-sm focus:border-brand-red outline-none">
                </div>
                <label class="flex items-center gap-2 text-sm cursor-pointer">
                    <input type="checkbox" name="is_featured" value="1" {{ old('is_featured', $product->is_featured) ? 'checked' : '' }} class="rounded border-gray-300 text-brand-red focus:ring-brand-red">
                    Featured tab
                </label>
                <label class="flex items-center gap-2 text-sm cursor-pointer">
                    <input type="checkbox" name="is_on_sale" value="1" {{ old('is_on_sale', $product->is_on_sale) ? 'checked' : '' }} class="rounded border-gray-300 text-brand-red focus:ring-brand-red">
                    On Sale tab
                </label>
                <label class="flex items-center gap-2 text-sm cursor-pointer">
                    <input type="checkbox" name="is_top_rated" value="1" {{ old('is_top_rated', $product->is_top_rated) ? 'checked' : '' }} class="rounded border-gray-300 text-brand-red focus:ring-brand-red">
                    Top Rated tab
                </label>
            </div>

            <!-- Categories -->
            @php
                $pickerSelected = array_values(array_unique(array_map('intval', (array) old('category_ids', $product->categories->pluck('id')->prepend($product->category_id)->filter()->all()))));
                $pickerMain = (int) old('category_id', $product->category_id) ?: null;
            @endphp
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3" x-data="categoryManager(@js($pickerSelected), @js($pickerMain))">
                <h2 class="font-semibold text-gray-800 pb-2 border-b border-gray-100 flex items-center justify-between">
                    <span>Product Categories</span>
                    <span class="text-xs font-normal text-gray-500"><span x-text="selected.length"></span> selected</span>
                </h2>
                <p class="text-xs text-gray-500">Tick every category this product should show in. The <span class="font-semibold text-brand-red">Main</span> one is used for the product's breadcrumb and SEO; click a pill to change it.</p>
                <div class="max-h-60 overflow-y-auto space-y-1 pr-2 custom-scrollbar text-sm">
                    <template x-for="cat in categories" :key="cat.id">
                        <div class="flex items-center justify-between gap-2 p-1 hover:bg-gray-50 rounded">
                            <label class="flex min-w-0 flex-1 items-center gap-2 cursor-pointer">
                                <input type="checkbox" name="category_ids[]" :value="cat.id" :checked="selected.includes(cat.id)" @change="toggle(cat.id, $event.target.checked)" class="rounded text-brand-red bg-white border-gray-300 focus:ring-brand-red">
                                <span class="truncate text-gray-700" x-text="cat.name"></span>
                            </label>
                            <label x-show="selected.includes(cat.id)" class="shrink-0 cursor-pointer rounded-full px-2 py-0.5 text-[11px] font-semibold transition" :class="main === cat.id ? 'bg-brand-red text-white' : 'bg-gray-100 text-gray-500 hover:bg-gray-200'">
                                <input type="radio" name="category_id" :value="cat.id" :checked="main === cat.id" @change="main = cat.id" class="sr-only">
                                <span x-text="main === cat.id ? 'Main' : 'Set main'"></span>
                            </label>
                        </div>
                    </template>
                </div>

                <div x-show="showAddCategory" class="pt-2 border-t border-gray-100 mt-2" style="display: none;" x-transition>
                    <div class="flex gap-2 mb-1">
                        <input type="text" x-model="newCategoryName" placeholder="Category name" @keydown.enter.prevent="addCategory()" class="w-full border border-gray-200 rounded px-2 py-1.5 text-sm focus:border-brand-red outline-none">
                        <button type="button" @click="addCategory()" :disabled="isAdding" class="bg-gray-100 px-3 py-1.5 rounded text-sm font-medium hover:bg-gray-200 disabled:opacity-50">Add</button>
                    </div>
                </div>
                
                <button type="button" @click="showAddCategory = !showAddCategory" x-show="!showAddCategory" class="text-xs font-medium text-brand-red hover:underline mt-2 inline-block"><i class="bi bi-plus"></i> Add new category</button>
            </div>

            <!-- Media / Image -->
            @php
                // web_url is pre-computed in the controller (works for local, R2, S3)
                $adminProductMainImageUrl = $product->image
                    ? \App\Support\ProductMediaPath::publicUrl($product->image)
                    : null;
            @endphp
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-5">
                <div>
                    <h2 class="font-semibold text-gray-800 pb-2 border-b border-gray-100">Main Product Image</h2>
                    <div x-data='{ mainPreview: @json($adminProductMainImageUrl), originalMainUrl: @json($adminProductMainImageUrl), mainImageError: null }'>
                        <input type="file" name="main_image" accept="image/*"
                            x-on:change="
                                mainImageError = null;
                                const f = $event.target.files[0];
                                if(!f) {
                                    mainPreview = originalMainUrl;
                                    return;
                                }
                                const ext = (f.name.split('.').pop() || '').toLowerCase();
                                const allowed = ['jpeg','jpg','png','webp'];
                                if(!allowed.includes(ext) && !(f.type && f.type.startsWith('image/'))) {
                                    mainImageError = 'Main product image must be jpeg/png/jpg/webp only.';
                                    mainPreview = originalMainUrl;
                                    $event.target.value = '';
                                    return;
                                }
                                let r = new FileReader();
                                r.onload = e => mainPreview = e.target.result;
                                r.readAsDataURL(f);
                            "
                            class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded file:border-0 file:text-sm file:font-semibold file:bg-red-50 file:text-brand-red hover:file:bg-red-100 mb-2 cursor-pointer mt-2">
                        
                        <div class="mt-2 text-center bg-gray-50 rounded border border-gray-200 p-2 min-h-[150px] flex items-center justify-center">
                            <img :src="mainPreview" class="w-full max-w-[200px] aspect-square object-contain rounded mx-auto" x-show="mainPreview">
                            <span x-show="!mainPreview" class="text-xs text-gray-400">No main image</span>
                        </div>
                        <div x-show="mainImageError" class="mt-2 text-xs text-red-600">
                            <span x-text="mainImageError"></span>
                        </div>
                        <div class="mt-3">
                            <label class="block text-xs font-semibold text-gray-500 mb-1 uppercase">Main Image ALT Text</label>
                            <input type="text" name="main_image_alt" value="{{ old('main_image_alt', $product->seo_data['main_image_alt'] ?? '') }}" placeholder="Main product image ALT text (SEO)"
                                class="w-full border border-gray-200 rounded px-3 py-1.5 text-sm focus:border-brand-red outline-none">
                        </div>
                    </div>
                </div>

                <div>
                    <h2 class="font-semibold text-gray-800 pb-2 border-b border-gray-100">Product Gallery</h2>
                    
                    <div class="space-y-3 mb-4 mt-2" x-data='{ existingImages: @json($existingGalleryImagesForJs) }'>
                        <template x-for="(img, i) in existingImages" :key="img.id || i">
                            <div class="rounded border border-gray-200 p-2 bg-gray-50">
                                <div class="flex gap-3 items-start">
                                    <div class="relative group w-20 h-20 shrink-0 rounded border border-gray-200 overflow-hidden bg-white">
                                        <img :src="img.web_url || ''" class="w-full h-full object-cover">
                                        <button type="button" class="absolute inset-0 bg-black/50 opacity-0 group-hover:opacity-100 transition flex items-center justify-center text-white" @click="existingImages.splice(i, 1)">
                                            <i class="bi bi-trash text-xl text-red-400"></i>
                                        </button>
                                    </div>
                                    <div class="flex-1 min-w-0 space-y-1.5">
                                        <input type="hidden" name="existing_images[]" :value="img.id">
                                        <input type="text"
                                            :name="'existing_image_alts[' + img.id + ']'"
                                            x-model="img.alt_text"
                                            placeholder="Image ALT text (SEO)"
                                            class="w-full border border-gray-200 rounded px-2 py-1.5 text-xs focus:border-brand-red outline-none">
                                        <p class="text-[11px] text-gray-400">Describe what this image shows for SEO and accessibility.</p>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>

                    <div x-data="{
                        previews: [],
                        galleryFiles: [],
                        galleryError: null,
                        addGalleryFiles(event) {
                            this.galleryError = null;
                            const picked = Array.from(event.target.files || []);
                            event.target.value = '';
                            if (!picked.length) return;
                            const allowed = ['jpeg','jpg','png','webp'];
                            const invalid = picked.filter(f => {
                                const ext = (f.name.split('.').pop() || '').toLowerCase();
                                return !allowed.includes(ext) && !(f.type && f.type.startsWith('image/'));
                            });
                            if (invalid.length > 0) {
                                this.galleryError = 'Gallery images must be jpeg/png/jpg/webp only.';
                                return;
                            }
                            picked.forEach((f) => {
                                this.galleryFiles.push(f);
                                const reader = new FileReader();
                                reader.onload = (e) => {
                                    this.previews.push({ preview: e.target.result, name: f.name, alt: '' });
                                };
                                reader.readAsDataURL(f);
                            });
                        },
                        removeNewImage(index) {
                            this.previews.splice(index, 1);
                            this.galleryFiles.splice(index, 1);
                        },
                        syncFileInput() {
                            const input = this.$refs.galleryFileInput;
                            if (!input) return;
                            const dt = new DataTransfer();
                            this.galleryFiles.forEach((f) => dt.items.add(f));
                            input.files = dt.files;
                        },
                        init() {
                            const form = this.$el.closest('form');
                            if (!form) return;
                            // form.submit() does NOT fire the 'submit' event — patch the method directly.
                            const orig = form.submit.bind(form);
                            const self = this;
                            form.submit = function () { self.syncFileInput(); orig(); };
                            // Also handle real submit event (e.g. Enter key)
                            form.addEventListener('submit', () => this.syncFileInput());
                        }
                    }">
                        <label class="block text-xs font-semibold text-gray-500 mb-1 uppercase">Upload New Gallery Images</label>
                        <p class="text-[11px] text-gray-400 mb-2">Choose files one at a time or many together — each pick is added to the list below.</p>
                        <input type="file" x-ref="galleryFileInput" name="product_images[]" multiple accept="image/*"
                            @change="addGalleryFiles($event)"
                            class="w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded file:border-0 file:text-sm file:font-semibold file:bg-gray-100 file:text-gray-700 hover:file:bg-gray-200 mb-2 cursor-pointer mt-2">
                        
                        <div class="space-y-3" x-show="previews.length > 0">
                            <template x-for="(p, idx) in previews" :key="'new-' + idx + '-' + p.name">
                                <div class="rounded border border-gray-200 p-2 bg-gray-50">
                                    <div class="flex gap-3 items-start">
                                        <div class="relative group w-20 h-20 shrink-0">
                                            <img :src="p.preview" class="w-20 h-20 object-cover rounded border border-gray-200 shadow-sm opacity-90">
                                            <button type="button" class="absolute inset-0 bg-black/50 opacity-0 group-hover:opacity-100 transition flex items-center justify-center rounded"
                                                @click="removeNewImage(idx)" title="Remove">
                                                <i class="bi bi-trash text-lg text-red-300"></i>
                                            </button>
                                        </div>
                                        <div class="flex-1 min-w-0 space-y-1.5">
                                            <div class="text-xs text-gray-500 truncate" x-text="p.name"></div>
                                            <input type="text"
                                                name="product_image_alts[]"
                                                x-model="p.alt"
                                                placeholder="Image ALT text (SEO)"
                                                class="w-full border border-gray-200 rounded px-2 py-1.5 text-xs focus:border-brand-red outline-none">
                                            <p class="text-[11px] text-gray-400">Keep it descriptive (eg: "Outdoor PVC banner with full-color print").</p>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                        <div x-show="galleryError" class="mt-2 text-xs text-red-600">
                            <span x-text="galleryError"></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Material -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3">
                <h2 class="font-semibold text-gray-800 pb-2 border-b border-gray-100">Product Material</h2>
                <div class="flex gap-2 mb-1">
                    <input type="text" name="material" value="{{ old('material', $product->material) }}" placeholder="e.g. Acrylic, PVC, Canvas" class="w-full border border-gray-200 rounded px-3 py-1.5 text-sm focus:border-brand-red outline-none">
                </div>
                <div class="text-[11px] text-gray-400">Leave blank if not applicable. Used for frontend filtering.</div>
            </div>

            <!-- Product Tags -->
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 p-5 space-y-3">
                <h2 class="font-semibold text-gray-800 pb-2 border-b border-gray-100">Product Tags</h2>
                <div class="flex gap-2">
                    <input type="text" x-model="newTag" @keydown.enter.prevent="addTag" placeholder="Add new tag" class="w-full border border-gray-200 rounded-md px-3 py-1.5 text-sm focus:border-brand-red outline-none">
                    <button type="button" @click="addTag" class="px-3 bg-gray-100 text-gray-700 rounded-md text-sm border border-gray-200 hover:bg-gray-200 transition">Add</button>
                </div>
                
                <div class="flex flex-wrap gap-2 pt-2">
                    <template x-for="(tag, index) in selectedTags" :key="index">
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded bg-gray-100 text-gray-700 border border-gray-200 text-xs font-medium">
                            <span x-text="tag.name"></span>
                            <input type="hidden" name="tags[]" :value="tag.id">
                            <i class="bi bi-x cursor-pointer hover:text-red-500 pt-0.5" @click="removeTag(index)"></i>
                        </span>
                    </template>
                </div>
            </div>

        </div>
    </form>
</div>

<script>
    document.addEventListener('alpine:init', () => {
        Alpine.data('categoryManager', (initialSelected = [], initialMain = null) => ({
            showAddCategory: false,
            newCategoryName: '',
            isAdding: false,
            categories: @json($categories),
            selected: initialSelected.map(Number),
            main: initialMain ? Number(initialMain) : (initialSelected.length ? Number(initialSelected[0]) : null),
            toggle(id, on) {
                if (on) {
                    if (!this.selected.includes(id)) this.selected.push(id);
                    if (this.main === null) this.main = id;
                } else {
                    this.selected = this.selected.filter((x) => x !== id);
                    if (this.main === id) this.main = this.selected.length ? this.selected[0] : null;
                }
            },
            async addCategory() {
                if(!this.newCategoryName.trim()) return;
                this.isAdding = true;
                try {
                    const res = await fetch('{{ route('admin.products.ajax.categories') }}', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                        body: JSON.stringify({ name: this.newCategoryName })
                    });
                    const data = await res.json();
                    if(data.id) {
                        this.categories.push(data);
                        this.toggle(Number(data.id), true);
                        this.showAddCategory = false;
                        this.newCategoryName = '';
                    }
                } catch(err) {
                    console.error(err);
                } finally {
                    this.isAdding = false;
                }
            }
        }));

        Alpine.data('productForm', () => ({
            title: @json(old('name', $product->name)),
            slug: @json(old('slug', $product->slug)),
            shortDesc: @json(old('short_description', $product->short_description ?? '')),
            seoTitle: @json(old('seo_title', $product->seo_data['seo_title'] ?? '')),
            seoDesc: @json(old('seo_description', $product->seo_data['seo_description'] ?? '')),
            price: @json(old('price', $product->price)),
            salePrice: @json(old('sale_price', $product->compare_price)),
            costPrice: @json(old('cost_price', $product->cost_price)),
            manageStock: @json((bool) old('manage_stock', $product->manage_stock)),
            productType: @json(old('product_type', $product->product_type ?? 'simple')),
            isVirtual: @json((bool) old('is_virtual', $product->is_virtual)),
            isDownloadable: @json((bool) old('is_downloadable', $product->is_downloadable)),
            tab: 'general',
            
            tierPricingEnabled: @json($product->priceTiers->whereNull('product_variation_id')->count() > 0),
            priceTiers: @json($product->priceTiers->whereNull('product_variation_id')->values()->toArray()),

            // Page Display Configuration (defaults built in controller; avoids Blade json-directive parse bugs)
            pageSettings: @json($pageSettingsForJs),
            
            // Customization
            custSettings: @json($customizationSettingsForJs),
            custFields: @json(old('customization_fields', $customizationFieldsForJs)),
            additionalServices: @json(old('additional_services', $additionalServicesForJs ?? [])),
            
            // Attributes & Variations
            attributes: [],
            newAttributeName: '',
            customAttributeName: '',
            variations: @json($variationsForJs),
            isGeneratingVariations: false,

            init() {
                const rawAttributes = @json(old('attributes_config', $product->attributes_config ?? []));
                this.attributes = this.normalizeAttributes(rawAttributes);
            },

            normalizeAttributes(raw) {
                let list = raw;
                if (typeof list === 'string') {
                    try { list = JSON.parse(list); } catch (e) { list = []; }
                }
                if (!Array.isArray(list)) return [];
                return list.map((attr) => this.normalizeAttribute(attr));
            },

            normalizeAttribute(attr) {
                const row = attr && typeof attr === 'object' ? attr : {};
                let valuesStr = typeof row.valuesStr === 'string' ? row.valuesStr : '';
                if (!valuesStr.trim()) {
                    if (Array.isArray(row.values)) {
                        valuesStr = row.values.map((value) => String(value ?? '').trim()).filter(Boolean).join('|');
                    } else if (typeof row.values === 'string') {
                        valuesStr = row.values;
                    }
                }
                const flag = row.used_for_variations;
                const optionImages = row.option_images && typeof row.option_images === 'object' && !Array.isArray(row.option_images)
                    ? { ...row.option_images }
                    : {};
                return {
                    name: row.name == null ? '' : String(row.name),
                    valuesStr,
                    used_for_variations: flag === true || flag === 1 || flag === '1' || flag === 'true',
                    option_images: optionImages,
                };
            },

            // Option photos: value => "main" | gallery image id (as string)
            photoChoices: @json($optionPhotoChoicesForJs),

            setOptionPhoto(attr, value, key) {
                const next = { ...(attr.option_images || {}) };
                if (key) next[value] = key; else delete next[value];
                attr.option_images = next;
            },

            matchPhotosInOrder(attr) {
                const next = {};
                this.attributeValues(attr).forEach((value, i) => {
                    if (this.photoChoices[i]) next[value] = this.photoChoices[i].key;
                });
                attr.option_images = next;
            },

            attributeValues(attr) {
                return String(attr && attr.valuesStr ? attr.valuesStr : '')
                    .split('|')
                    .map((value) => value.trim())
                    .filter((value) => value.length > 0);
            },
            
            // Tags
            newTag: '',
            selectedTags: @json($product->tags),
            
            get variationsEnabled() {
                return this.attributes.some(a => a.used_for_variations && this.attributeValues(a).length > 0);
            },
            
            generateSlug() {
                if(!this.slug) {
                    this.slug = this.title.toLowerCase().replace(/[^\w\s-]/g, '').replace(/[\s_-]+/g, '-').replace(/^-+|-+$/g, '');
                }
            },
            
            calculateMargin() {
                let p = parseFloat(this.price) || 0;
                let c = parseFloat(this.costPrice) || 0;
                if(p > 0 && c > 0 && p > c) {
                    return Math.round(((p - c) / p) * 100);
                }
                return 0;
            },
            
            addAttribute() {
                const name = String(this.newAttributeName || this.customAttributeName || '').trim();
                if (!name) {
                    this.$nextTick(() => this.$refs.customAttributeName && this.$refs.customAttributeName.focus());
                    return;
                }
                if (!this.attributes.find(a => a.name === name)) {
                    this.attributes.push({ name: name, valuesStr: '', used_for_variations: false, option_images: {} });
                }
                this.newAttributeName = '';
                this.customAttributeName = '';
            },
            
            removeAttribute(index) {
                this.attributes.splice(index, 1);
            },
            
            saveAttributes() {
                alert('Attributes configured. If you checked "Used for variations", you can now generate variations in the Variations tab.');
                this.tab = 'variations';
            },
            
            async generateVariations() {
                const validAttributes = this.attributes
                    .filter(a => a.used_for_variations)
                    .map(a => ({ name: a.name, values: this.attributeValues(a) }))
                    .filter(a => a.name && a.values.length > 0);

                if (validAttributes.length === 0) return;

                this.isGeneratingVariations = true;
                try {
                    const response = await fetch('{{ route('admin.products.ajax.generate-variations') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({ attributes: validAttributes })
                    });
                    const data = await response.json();
                    
                    if(data.variations) {
                        // Append to existing variations instead of wiping them entirely,
                        // but for simplicity of this demo we will just merge cautiously or replace.
                        // A true WC system marks existing combos. Here we blindly replace for simplicity.
                        // Only ask before wiping when variations already exist.
                        // (e.g. converting a Simple product to Variable) there is nothing
                        // to lose, and the native dialog blocks automated admin use.
                        if(this.variations.length === 0 || confirm('This will wipe out current variations and regenerate them. Continue?')) {
                            this.variations = data.variations;
                        }
                    }
                } catch(e) {
                    console.error('Error generating variations', e);
                    alert('Error generating variations');
                } finally {
                    this.isGeneratingVariations = false;
                }
            },
            
            removeVariation(index) {
                // No native confirm here: it blocks automated admin use, and removal
                // is only in-memory until the product form is saved (reloading the
                // page restores the variation).
                this.variations.splice(index, 1);
            },
            
            async addTag() {
                let text = this.newTag.trim();
                let tags = text.split(',').map(t => t.trim()).filter(t => t);
                
                for(let t of tags) {
                    if(!this.selectedTags.find(st => st.name.toLowerCase() === t.toLowerCase())) {
                        try {
                            const response = await fetch('{{ route('admin.products.ajax.tags') }}', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json',
                                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                                },
                                body: JSON.stringify({ name: t })
                            });
                            const tagObj = await response.json();
                            this.selectedTags.push(tagObj);
                        } catch(e) {
                            console.error('Error creating tag', e);
                        }
                    }
                }
                this.newTag = '';
            },
            
            removeTag(index) {
                this.selectedTags.splice(index, 1);
            }
        }));
    });
</script>

<style>
.custom-scrollbar::-webkit-scrollbar { width: 6px; }
.custom-scrollbar::-webkit-scrollbar-track { background: #f1f5f9; border-radius: 4px; }
.custom-scrollbar::-webkit-scrollbar-thumb { background: #cbd5e1; border-radius: 4px; }
.custom-scrollbar::-webkit-scrollbar-thumb:hover { background: #94a3b8; }
</style>
@endsection
