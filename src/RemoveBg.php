<?php

namespace Mtownsend\RemoveBg;

use Exception;
use GuzzleHttp\Client as Guzzle;

/**
 * @author Mark Townsend
 * @author Flintglade (choice of service)
 */
class RemoveBg
{
    const HELP = 'https://flintglade.com/background-removal/';

    const HEX = '/^([0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})$/i';

    const SHADOWS = ['add_shadow', 'shadow_type', 'shadow_opacity'];

    /**
     * 'lacks' holds what a service would drop without saying so, or cannot do at all
     */
    const SERVICES = [
        'api4ai' => ['url' => 'https://api4ai.cloud/img-bg-removal/v1/rbg/v1.0/removebg'],
        'cutmatte' => ['url' => 'https://api.cutmatte.com/v1.0/removebg'],
        'photoroom' => [
            'url' => 'https://sdk.photoroom.com/v1/segment',
            'lacks' => ['image_url', 'bg_image_url', 'bg_image_file', 'roi', 'scale', 'position', 'crop_margin'],
            'formats' => ['png', 'jpg', 'webp'],
        ],
        'shortpixel' => [
            'url' => 'https://remove-bg-di.shortpixel.com/v1.0/removebg',
            'lacks' => ['roi', 'scale', 'position', 'crop', 'crop_margin'],
        ],
        'removebg' => ['url' => 'https://api.remove.bg/v1.0/removebg'],
        'rembg' => [
            'url' => 'http://127.0.0.1:7000/api/remove',
            'lacks' => ['bg_image_url', 'bg_image_file', 'roi', 'scale', 'position', 'crop', 'crop_margin'],
            'formats' => ['png'],
        ],
    ];

    /**
     * The api key from the service you chose
     *
     * @var string
     */
    public $apiKey;

    /**
     * Additional request parameters to be included in the body of the api call
     * @var array
     */
    public $body = [];

    /**
     * The address requests go to. Filled in from the service when empty
     *
     * @var string|null
     */
    public $endpoint;

    /**
     * api4ai, cutmatte, photoroom, shortpixel, removebg or rembg.
     * Empty when only an endpoint is given
     *
     * @var string
     */
    public $service;

    /**
     * The name the image should be returned as
     *
     * @var string
     */
    public $fileName;

    /**
     * The request headers
     * @var array
     */
    public $headers;

    /**
     * How the picture is given: image_url, image_file or image_file_b64
     * @var string
     */
    public $imageFormat;

    /**
     * The url, base64 encoded, or raw image
     *
     * @var string
     */
    public $payload;

    /**
     * A string used internally to specify the format the image is returned as
     *
     * @var string
     */
    public $returnFormat;

    /**
     * The api response
     *
     * @var \GuzzleHttp\Psr7\Response
     */
    public $response;

    /**
     * The Guzzle request options
     *
     * @var array
     */
    public $requestOptions;

    /**
     * Instantiate the RemoveBg class
     *
     * @param string $apiKey The api key from the service you chose. rembg needs none
     * @param array  $headers Request http headers
     * @param string|null $service Defaults to the BACKGROUND_REMOVAL_SERVICE environment variable
     * @param string|null $endpoint Another address, defaults to BACKGROUND_REMOVAL_ENDPOINT
     */
    public function __construct($apiKey = '', $headers = [], $service = null, $endpoint = null)
    {
        $this->apiKey = $apiKey;
        $this->returnFormat = 'raw';
        $this->service = strtolower($service ?: $this->env('BACKGROUND_REMOVAL_SERVICE'));
        $this->endpoint = $endpoint ?: $this->env('BACKGROUND_REMOVAL_ENDPOINT') ?: null;
        $this->headers = $headers;
        $this->header('User-Agent', 'background-removal-client (github.com/flintglade-tools/background-removal-client-php)');
        $this->requestOptions = [
            'http_errors' => false,
            'decode_content' => false
        ];
        $this->setApiKey();
    }

    /**
     * Fetch the account's credit balance and free API calls
     *
     * @param bool $getResponseAsObject Whether or not the response should be returned as an object or array
     * @return mixed The balance, in the shape remove.bg used
     */
    public function account($getResponseAsObject = true)
    {
        $endpoint = $this->resolveEndpoint();
        if ($this->service === 'rembg') {
            throw new Exception('rembg runs on your own machine and has no account');
        }
        $photoroom = $this->service === 'photoroom';
        $request = new Guzzle();
        $this->response = $request->request(
            'GET',
            $photoroom ? 'https://image-api.photoroom.com/v2/account' : str_replace('/removebg', '/account', $endpoint),
            array_merge($this->requestOptions, ['headers' => $this->headers])
        );

        if ($this->hasErrors()) {
            return $this->throwApiException();
        }

        $body = (string) $this->response->getBody();
        if ($photoroom) {
            $left = json_decode($body, true)['images']['available'] ?? 0;
            $body = json_encode(['data' => ['attributes' => [
                'credits' => ['total' => $left, 'subscription' => $left, 'payg' => 0, 'enterprise' => 0],
                'api' => ['free_calls' => 0, 'sizes' => 'all'],
            ]]]);
        }
        return json_decode($body, $getResponseAsObject ? false : true);
    }

    /**
     * Accepts a base64 encoded image string
     * and utilizes the service's upload feature
     *
     * @param  string $base64 Base64 encoded image
     * @return RemoveBg
     */
    public function base64(string $base64)
    {
        $this->imageFormat = 'image_file_b64';
        $this->payload = $base64;
        return $this;
    }

    /**
     * Accepts an associative array of data which will be
     * added to the request body of the api call
     *
     * @param  array  $body
     * @return RemoveBg
     */
    public function body(array $body)
    {
        $this->body = array_merge($this->body, $body);
        return $this;
    }

    /**
     * The address of the chosen service
     *
     * @return string
     */
    protected function resolveEndpoint()
    {
        $known = isset(static::SERVICES[$this->service]);
        if (!$known && ($this->service || !$this->endpoint)) {
            throw new Exception(
                ($this->service ? "Unknown background removal service \"{$this->service}\"" : 'No background removal service chosen')
                . '. Set BACKGROUND_REMOVAL_SERVICE to one of: ' . implode(', ', array_keys(static::SERVICES))
                . '. What each one costs and where to get a key: ' . static::HELP
            );
        }
        return $this->endpoint ?: static::SERVICES[$this->service]['url'];
    }

    /**
     * Read an environment variable, however the framework loaded it
     *
     * @return string
     */
    protected function env($name)
    {
        return (string) ($_ENV[$name] ?? $_SERVER[$name] ?? (getenv($name) ?: ''));
    }

    /**
     * Accepts a path to an image file
     * and utilizes the service's upload feature
     *
     * @param  string $file Path to image
     * @param  string $name The file name
     * @return RemoveBg
     */
    public function file(string $file, $name = '')
    {
        $this->imageFormat = 'image_file';
        $this->payload = $file;
        $this->fileName = empty($name) ? basename($file) : $name;
        return $this;
    }

    /**
     * The options that were really set, as strings, checked against the service
     *
     * @return array
     */
    protected function formatBody()
    {
        $defaults = ['scale' => 'original', 'position' => 'original', 'roi' => '0% 0% 100% 100%', 'shadow_type' => 'none'];
        $body = [];
        foreach ($this->body as $key => $value) {
            if (in_array($value, [null, '', false, 'false', $defaults[$key] ?? null], true)) {
                continue;
            }
            $body[$key] = $value === true ? 'true' : (is_scalar($value) ? (string) $value : $value);
        }

        $service = static::SERVICES[$this->service] ?? [];
        if (isset($service['lacks'])) {
            $missing = array_keys(array_intersect_key(
                $body + [$this->imageFormat => true],
                array_flip(array_merge($service['lacks'], static::SHADOWS))
            ));
            $format = $body['format'] ?? 'auto';
            if ($format !== 'auto' && isset($service['formats']) && !in_array($format, $service['formats'], true)) {
                $missing[] = "format=$format";
            }
            if ($missing) {
                throw new Exception(
                    "{$this->service} does not support: " . implode(', ', $missing)
                    . '. Leave it out or choose a service that has it. What each one can do: ' . static::HELP
                );
            }
        }

        if ($this->service === 'photoroom') {
            unset($body['type'], $body['type_level']);
            $sizes = ['small' => 'preview', 'regular' => 'preview', '4k' => 'full', 'auto' => 'full'];
            $size = $body['size'] ?? 'preview';
            $body['size'] = $sizes[$size] ?? $size;
            if (($body['format'] ?? null) === 'auto') {
                unset($body['format']);
            }
            if (preg_match(static::HEX, $body['bg_color'] ?? '')) {
                $body['bg_color'] = '#' . $body['bg_color'];
            }
        }
        if ($this->service === 'rembg') {
            $rembg = ['model' => $this->env('REMBG_MODEL') ?: 'isnet-general-use'];
            if (($body['channels'] ?? null) === 'alpha') {
                $rembg['om'] = 'true';
            }
            if (isset($body['bg_color'])) {
                $rembg['bgc'] = $this->hexToRgba($body['bg_color']);
            }
            return $rembg;
        }
        return $body;
    }

    /**
     * rembg takes colors as "r,g,b,a"
     *
     * @return string
     */
    protected function hexToRgba($color)
    {
        $hex = ltrim($color, '#');
        if (!preg_match(static::HEX, $hex)) {
            throw new Exception("rembg needs bg_color as a hex code such as 81d4fa, got \"$color\"");
        }
        if (strlen($hex) < 6) {
            $hex = preg_replace('/./', '$0$0', $hex);
        }
        return implode(',', array_map('hexdec', str_split($hex, 2)));
    }

    /**
     * The picture and the options as one multipart form
     *
     * @return array
     */
    protected function formatPayload()
    {
        if ($this->imageFormat === 'image_file' && !is_readable($this->payload)) {
            throw new Exception("Could not read {$this->payload}");
        }

        $parts = [];
        foreach ($this->formatBody() as $name => $contents) {
            $parts[] = ['name' => $name, 'contents' => $contents];
        }
        if ($this->imageFormat === 'image_url') {
            $parts[] = ['name' => 'image_url', 'contents' => $this->payload];
        } else {
            $isFile = $this->imageFormat === 'image_file';
            $parts[] = [
                'name' => $this->service === 'rembg' ? 'file' : 'image_file',
                'contents' => $isFile
                    ? file_get_contents($this->payload)
                    : base64_decode(preg_replace('/^data:[^,]*,/', '', $this->payload)),
                'filename' => $isFile ? $this->fileName : 'image',
            ];
        }
        return ['multipart' => $parts];
    }

    /**
     * Send the api request and get the result as a string
     *
     * @return string Base64 or raw image, depending on the return format
     */
    public function get()
    {
        $this->send();
        return $this->getImageContents();
    }

    /**
     * Get the image as base64
     *
     * @return string Base64 encoded image
     */
    public function getBase64()
    {
        $this->send();
        return $this->getBase64Image();
    }

    /**
     * Get the image from the response, base64 encoded
     *
     * @return string Base64 encoded image string
     */
    protected function getBase64Image()
    {
        return base64_encode($this->getRawImage());
    }

    /**
     * Get the image contents
     *
     * @return string Raw or base64 image contents
     */
    protected function getImageContents()
    {
        switch ($this->returnFormat) {
            case 'raw':
                return $this->getRawImage();
                break;
            case 'base64':
                return $this->getBase64Image();
                break;
        }
    }

    /**
     * Get the raw image string from
     * the service's response
     *
     * @return strong Raw image string
     */
    protected function getRawImage()
    {
        return (string) $this->response->getBody();
    }

    /**
     * Determine if the response contained errors
     *
     * @return bool true for error, false for successful
     */
    protected function hasErrors()
    {
        return $this->response->getStatusCode() !== 200;
    }

    /**
     * Set a single api request header
     *
     * @param  string $key The header key
     * @param  string $value The header value
     * @return RemoveBg
     */
    public function header(string $key, string $value)
    {
        $this->headers([$key => $value]);
        return $this;
    }

    /**
     * Set the api request's headers
     *
     * @param  array  $headers An associative array of headers
     * @return RemoveBg
     */
    public function headers(array $headers = [])
    {
        $this->headers = array_merge($this->headers, $headers);
        return $this;
    }

    /**
     * Set request options for the api request
     *
     * @param  array  $options
     * @return RemoveBg
     */
    public function requestOptions(array $options)
    {
        $this->requestOptions = array_merge($this->requestOptions, $options);
        return $this;
    }

    /**
     * Save the image to the file system
     *
     * @param  string  $path
     * @param  bool  $lock
     * @return int
     */
    public function save($path, $lock = false)
    {
        $this->send();
        return file_put_contents($path, $this->getImageContents(), $lock ? LOCK_EX : 0);
    }

    /**
     * Set the api key as a header
     *
     * @return void
     */
    protected function setApiKey()
    {
        if (!empty($this->apiKey)) {
            $this->headers(['X-API-Key' => $this->apiKey]);
        } elseif ($this->service !== 'rembg') {
            throw new Exception('You must supply a valid API key');
        }
    }

    /**
     * Send the api request
     *
     * @return void
     */
    protected function send()
    {
        $endpoint = $this->resolveEndpoint();
        $payload = $this->formatPayload();
        $method = 'POST';
        if ($this->service === 'rembg' && $this->imageFormat === 'image_url') {
            $method = 'GET';
            $payload = ['query' => ['url' => $this->payload] + $this->formatBody()];
        }

        $request = new Guzzle();
        $this->response = $request->request($method, $endpoint, array_merge(
            $this->requestOptions,
            ['headers' => $this->headers],
            $payload
        ));

        if ($this->hasErrors()) {
            return $this->throwApiException();
        }
    }

    /**
     * Throw an Exception with the error text
     * provided by the service
     *
     * @return Exception
     */
    protected function throwApiException()
    {
        $response = json_decode((string) $this->response->getBody(), true);
        if (!empty($response['errors'])) {
            throw new Exception(implode(' - ', reset($response['errors'])));
        }
        $detail = $response['detail'] ?? $response['error']['message'] ?? $response['message'] ?? null;
        if ($detail === null) {
            $detail = 'The service answered with status ' . $this->response->getStatusCode();
        }
        throw new Exception(is_string($detail) ? $detail : json_encode($detail));
    }

    /**
     * Accepts a fully qualified image url
     * and utilizes the service's image_url feature
     *
     * @param  string $url Fully qualfied image url
     * @return RemoveBg
     */
    public function url(string $url)
    {
        $this->imageFormat = 'image_url';
        $this->payload = $url;
        return $this;
    }
}
