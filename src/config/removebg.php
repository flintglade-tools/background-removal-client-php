<?php

return [

    /*
     * Who removes the background: api4ai, cutmatte, photoroom, shortpixel,
     * removebg (contracts that still work) or rembg (your own machine)
     */
    'service' => env('BACKGROUND_REMOVAL_SERVICE'),

    /*
     * Your api key from that service
     */
    'api_key' => env('BACKGROUND_REMOVAL_KEY'),

    /*
     * Only for another address, such as your own rembg server
     */
    'endpoint' => env('BACKGROUND_REMOVAL_ENDPOINT'),
];
