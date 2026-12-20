<?php

return [

    /*
    | The PrintWorks ERP reads orders, quote requests and waiting chats from /api/v1/erp with this token.
    | The ERP has the same value in WEBSITE_API_TOKEN. Empty or shorter than 32 characters = the link is off.
    */
    'token' => env('ERP_API_TOKEN'),

];
