<?php

use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Mtownsend\RemoveBg\RemoveBg;
use PHPUnit\Framework\TestCase;

class RemoveBgTest extends TestCase
{
    private $sent = [];
    private $photo;

    protected function setUp(): void
    {
        putenv('BACKGROUND_REMOVAL_SERVICE');
        putenv('BACKGROUND_REMOVAL_ENDPOINT');
        $this->photo = tempnam(sys_get_temp_dir(), 'photo');
        file_put_contents($this->photo, "\xff\xd8\xff photo");
    }

    protected function tearDown(): void
    {
        unlink($this->photo);
    }

    private function client($service, ...$responses)
    {
        $stack = HandlerStack::create(new MockHandler($responses ?: [new Response(200, [], 'PNG bytes')]));
        $stack->push(Middleware::history($this->sent));
        return (new RemoveBg('key1', [], $service))->requestOptions(['handler' => $stack]);
    }

    private function request()
    {
        return $this->sent[count($this->sent) - 1]['request'];
    }

    private function fields()
    {
        preg_match_all('/name="([^"]+)"(?:; filename="[^"]*")?\r\n(?:[^\r]+\r\n)*\r\n(.*?)\r\n--/s', (string) $this->request()->getBody(), $m);
        return array_combine($m[1], $m[2]);
    }

    private function message(callable $call)
    {
        try {
            $call();
        } catch (Exception $e) {
            return $e->getMessage();
        }
        $this->fail('Nothing was thrown');
    }

    public function testFileUrlAndBase64()
    {
        $this->assertSame('PNG bytes', $this->client('cutmatte')->file($this->photo, 'cat.jpg')->body(['size' => 'full', 'crop' => true, 'add_shadow' => false])->get());
        $this->assertSame('https://api.cutmatte.com/v1.0/removebg', (string) $this->request()->getUri());
        $this->assertSame('key1', $this->request()->getHeaderLine('X-Api-Key'));
        $this->assertSame(['size' => 'full', 'crop' => 'true', 'image_file' => "\xff\xd8\xff photo"], $this->fields());
        $this->assertStringContainsString('filename="cat.jpg"', (string) $this->request()->getBody());

        $this->assertSame(base64_encode('PNG bytes'), $this->client('api4ai')->url('https://example.com/a.jpg')->getBase64());
        $this->assertSame(['image_url' => 'https://example.com/a.jpg'], $this->fields());

        foreach (['', 'data:image/jpeg;base64,'] as $prefix) {
            $this->client('shortpixel')->base64($prefix . base64_encode('raw photo'))->get();
            $this->assertSame(['image_file' => 'raw photo'], $this->fields());
        }
    }

    public function testSave()
    {
        $out = tempnam(sys_get_temp_dir(), 'out');
        $this->client('cutmatte')->file($this->photo)->save($out);
        $this->assertSame('PNG bytes', file_get_contents($out));
        unlink($out);
    }

    public function testGetBase64DoesNotChangeLaterCalls()
    {
        $client = $this->client('cutmatte', new Response(200, [], 'one'), new Response(200, [], 'two'))->file($this->photo);
        $this->assertSame(base64_encode('one'), $client->getBase64());
        $this->assertSame('two', $client->get());
    }

    public function testNothingIsSavedWhenTheServiceFails()
    {
        $out = sys_get_temp_dir() . '/background-removal-client-none.png';
        $client = $this->client('cutmatte', new Response(502, [], '<html>Bad gateway</html>'));
        $this->assertSame('The service answered with status 502', $this->message(function () use ($client, $out) {
            $client->file($this->photo)->save($out);
        }));
        $this->assertFalse(file_exists($out));
    }

    public function testServiceAndEndpointFromTheEnvironment()
    {
        putenv('BACKGROUND_REMOVAL_SERVICE=API4AI');
        $this->client(null)->file($this->photo)->get();
        $this->assertSame('api4ai.cloud', $this->request()->getUri()->getHost());
        putenv('BACKGROUND_REMOVAL_ENDPOINT=https://example.com/v1.0/removebg');
        $this->client(null)->file($this->photo)->get();
        $this->assertSame('example.com', $this->request()->getUri()->getHost());
    }

    public function testEndpointAloneStillWorks()
    {
        $client = $this->client(null);
        $client->endpoint = 'https://example.com/v1.0/removebg';
        $client->file($this->photo)->body(['roi' => '0 0 9 9'])->get();
        $this->assertSame('https://example.com/v1.0/removebg', (string) $this->request()->getUri());
    }

    public function testNoServiceOrAnUnknownOneIsRefusedBeforeSending()
    {
        foreach ([null, 'nope'] as $service) {
            $this->assertStringContainsString('Set BACKGROUND_REMOVAL_SERVICE to one of', $this->message(function () use ($service) {
                $this->client($service)->file($this->photo)->get();
            }));
        }
        $this->assertSame([], $this->sent);
    }

    public function testOptionsAServiceWouldIgnoreAreRefused()
    {
        $cases = [
            ['shortpixel', ['crop' => true, 'scale' => '50%'], 'crop, scale'],
            ['photoroom', ['bg_image_url' => 'https://example.com/b.jpg'], 'bg_image_url'],
            ['rembg', ['format' => 'jpg'], 'format=jpg'],
        ];
        foreach ($cases as list($service, $body, $words)) {
            $this->assertStringContainsString("$service does not support: $words", $this->message(function () use ($service, $body) {
                $this->client($service)->file($this->photo)->body($body)->get();
            }));
        }
        $this->assertStringContainsString('image_url', $this->message(function () {
            $this->client('photoroom')->url('https://example.com/a.jpg')->get();
        }));
        $this->assertSame([], $this->sent);
        $this->client('shortpixel')->file($this->photo)->body(['crop' => false, 'scale' => 'original'])->get();
        $this->assertSame(['image_file'], array_keys($this->fields()));
    }

    public function testPhotoroom()
    {
        $this->client('photoroom')->file($this->photo)->body(['size' => '4k', 'type' => 'car', 'format' => 'auto', 'bg_color' => '81d4fa'])->get();
        $this->assertSame(['size', 'bg_color', 'image_file'], array_keys($this->fields()));
        $this->assertSame('full', $this->fields()['size']);
        $this->assertSame('#81d4fa', $this->fields()['bg_color']);

        $client = $this->client('photoroom', new Response(200, [], '{"images":{"available":80,"subscription":100},"plan":"basic"}'));
        $this->assertSame(80, $client->account()->data->attributes->credits->total);
    }

    public function testRembg()
    {
        $stack = HandlerStack::create(new MockHandler([new Response(200, [], 'PNG'), new Response(200, [], 'PNG')]));
        $stack->push(Middleware::history($this->sent));
        $client = (new RemoveBg('', [], 'rembg'))->requestOptions(['handler' => $stack]);
        $client->file($this->photo)->body(['bg_color' => '#fff', 'size' => 'full'])->get();
        $this->assertSame(['model' => 'isnet-general-use', 'bgc' => '255,255,255', 'file' => "\xff\xd8\xff photo"], $this->fields());
        $client->url('https://example.com/a.jpg?x=1&y=2')->body(['bg_color' => ''])->get();
        parse_str($this->request()->getUri()->getQuery(), $query);
        $this->assertSame('GET', $this->request()->getMethod());
        $this->assertSame(['url' => 'https://example.com/a.jpg?x=1&y=2', 'model' => 'isnet-general-use'], $query);
        $this->assertStringContainsString('no account', $this->message([$client, 'account']));
    }

    public function testAccount()
    {
        $body = '{"data":{"attributes":{"credits":{"total":50}}}}';
        $this->assertSame(50, $this->client('cutmatte', new Response(200, [], $body))->account()->data->attributes->credits->total);
        $this->assertSame('https://api.cutmatte.com/v1.0/account', (string) $this->request()->getUri());
        $this->assertSame(50, $this->client('cutmatte', new Response(200, [], $body))->account(false)['data']['attributes']['credits']['total']);
    }

    public function testErrorsFromEachService()
    {
        $cases = [
            [403, '{"errors":[{"title":"API Key invalid","code":"auth_failed"}]}', 'API Key invalid - auth_failed'],
            [400, '{"detail":"Please provide an image.","status_code":400,"type":"missing_image"}', 'Please provide an image.'],
            [401, '{"error":{"message":"No key."}}', 'No key.'],
        ];
        foreach ($cases as list($status, $body, $message)) {
            $this->assertSame($message, $this->message(function () use ($status, $body) {
                $this->client('cutmatte', new Response($status, [], $body))->file($this->photo)->get();
            }));
        }
    }

    public function testMissingKeyAndMissingFile()
    {
        $this->assertSame('You must supply a valid API key', $this->message(function () {
            new RemoveBg('', [], 'cutmatte');
        }));
        $this->assertStringContainsString('Could not read', $this->message(function () {
            $this->client('cutmatte')->file('/none.jpg')->get();
        }));
    }
}
