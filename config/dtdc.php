<?php

return [
    'auto_book' => env('DTDC_AUTO_BOOK', false),
    'booking_batch_size' => env('DTDC_BOOKING_BATCH_SIZE', 50),
    // Optional product filter. An empty list allows every store product.
    'approved_product_ids' => array_filter(array_map('trim', explode(',', (string) env('DTDC_APPROVED_PRODUCT_IDS', '')))),
    'api_key' => env('DTDC_API_KEY'),
    'customer_code' => env('DTDC_CUSTOMER_CODE'),
    'service_type' => env('DTDC_SERVICE_TYPE', 'B2C PREMIUM'),
    'commodity' => env('DTDC_COMMODITY'),
    'risk_surcharge' => env('DTDC_RISK_SURCHARGE', false),
    'booking_url' => env('DTDC_BOOKING_URL', 'https://pxapi.dtdc.in/api/customer/integration/consignment/softdata'),
    'label_url' => env('DTDC_LABEL_URL', 'https://pxapi.dtdc.in/api/customer/integration/consignment/shippinglabel/stream'),
    'webhook_token' => env('DTDC_WEBHOOK_TOKEN'),
    'cancel_url' => env('DTDC_CANCEL_URL', 'https://pxapi.dtdc.in/api/customer/integration/consignment/cancel'),
    'epod_url' => env('DTDC_EPOD_URL', 'https://pxapi.dtdc.in/api/customer/integration/consignment/ePodLabel'),
    'pincode_url' => env('DTDC_PINCODE_URL', 'https://smarttrack-ctbsplus.dtdc.com/ratecalapi/PincodeApiCall'),
    'pincode_token' => env('DTDC_PINCODE_TOKEN'),
    'tracking_auth_url' => env('DTDC_TRACKING_AUTH_URL', 'https://blktracksvc.dtdc.com/dtdc-api/api/dtdc/authenticate'),
    'tracking_url' => env('DTDC_TRACKING_URL', 'https://blktracksvc.dtdc.com/dtdc-api/rest/JSONCnTrk/getTrackDetails'),
    'tracking_username' => env('DTDC_TRACKING_USERNAME'),
    'tracking_password' => env('DTDC_TRACKING_PASSWORD'),
    'tracking_token' => env('DTDC_TRACKING_TOKEN'),
    'origin' => [
        'name' => env('DTDC_ORIGIN_NAME'),
        'phone' => env('DTDC_ORIGIN_PHONE'),
        'address_line_1' => env('DTDC_ORIGIN_ADDRESS'),
        'pincode' => env('DTDC_ORIGIN_PINCODE'),
        'city' => env('DTDC_ORIGIN_CITY'),
        'state' => env('DTDC_ORIGIN_STATE'),
    ],
];
