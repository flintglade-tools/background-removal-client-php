# Background removal client for PHP

Keeps code written for [`mtownsend/remove-bg`](https://github.com/mtownsend5512/remove-bg) working. remove.bg closed its self-service API on December 1, 2026. Its address still answers, with `API Key invalid - auth_failed` for a key it doesn't accept. This package has the same classes and methods, and sends your pictures to the service you choose.

It needs PHP 7.2.5 or later, and has the same Laravel support as before.

## Switch

1. Install it. Composer removes the old package, and your code keeps using `Mtownsend\RemoveBg\RemoveBg`.

   ```sh
   composer require flintglade/background-removal-client
   ```

2. Choose a service from the table below and get its key. [Prices, free allowances and where to sign up](https://flintglade.com/background-removal/).

3. Set the service in the environment, and put the new key where your remove.bg key was.

   ```sh
   BACKGROUND_REMOVAL_SERVICE=cutmatte
   ```

Then the code you have runs as it did:

```php
use Mtownsend\RemoveBg\RemoveBg;

$removebg = new RemoveBg($apiKey);
$removebg->file('images/avatar.jpg')->save('images/avatar.png');
$removebg->url('https://yoursite.com/photo.jpg')->body(['size' => 'full', 'crop' => true])->save('photo.png');
$bytes = $removebg->base64($encoded)->get();
$left = $removebg->account()->data->attributes->credits->total;
```

To choose the service in code, use the third argument: `new RemoveBg($apiKey, [], 'cutmatte')`. There is no default service, so a picture never goes to a company you didn't pick.

### Laravel

If you published `config/removebg.php` for the old package, add the service to it, so it still works when your configuration is cached:

```php
'service' => env('BACKGROUND_REMOVAL_SERVICE'),
'api_key' => env('BACKGROUND_REMOVAL_KEY'),
```

If you have no such file, run `php artisan vendor:publish --provider="Mtownsend\RemoveBg\Providers\RemoveBgServiceProvider"`. The `removebg()` helper and the facade work as before.

## Services

| Service | Runs | What it can't do |
|---|---|---|
| `api4ai` | API4AI | 3D shadows |
| `cutmatte` | Cutmatte | 3D and car shadows |
| `photoroom` | Photoroom | Take a picture by its URL, background pictures, `crop_margin`, `scale`, `position`, `roi`, shadows |
| `shortpixel` | ShortPixel | `crop`, `crop_margin`, `scale`, `position`, `roi`, shadows |
| `rembg` | [rembg](https://github.com/danielgatis/rembg) on your own machine, free and without a key | The same as ShortPixel, plus background pictures and any format but PNG |
| `removebg` | remove.bg, for contracts that still work | |

If you ask a service for something it can't do, the call throws and says which option it was. Some of them would otherwise return an ordinary cutout as if all went well.

**Another service that takes remove.bg requests:** set `BACKGROUND_REMOVAL_ENDPOINT` to its full address, or set `$removebg->endpoint`.

## Use your own machine

```sh
pip install "rembg[cpu,cli]"   # Python 3.12 or later
rembg s --host 127.0.0.1 --port 7000 --no-ui
```

Then set `BACKGROUND_REMOVAL_SERVICE=rembg` and leave the key empty. The first picture takes longer, because rembg downloads the model. For a rembg server at another address, set `BACKGROUND_REMOVAL_ENDPOINT`, for example `http://10.0.0.5:7000/api/remove`.

The model is `isnet-general-use`, which is under the Apache 2.0 license. Set `REMBG_MODEL` to use [another one](https://github.com/danielgatis/rembg#models), and check its license first: some of them don't allow commercial use.

## Three differences from the old package

- When a service is down (a 5xx answer), the call throws. The old package saved the error page as your picture.
- `true` in `body()` is sent as `true`. The old package sent `1`.
- Calling `getBase64()` no longer changes what a later `get()` or `save()` gives you.

## License

MIT, as before. Written by Mark Townsend as [mtownsend/remove-bg](https://github.com/mtownsend5512/remove-bg), with the choice of services added by [Flintglade](https://flintglade.com). Not affiliated with remove.bg or Canva, or with any of the services above.
