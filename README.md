# IkongDev REST API

A small Laravel package for building consistent API responses. Write your logic once, return a status such as `OK`, `Created` or `Fail`, and the package takes care of validation, error handling, cleanup hooks, logging, and the response format.

- Fluent `ApiResponse` builder: validate → process → respond
- Predictable response shape for every endpoint
- Controller style: extend `ApiController` and just `return` data (`store` answers `201`)
- Typed status classes for the common HTTP codes
- Multiple output formats: JSON, string, XML, plain text
- Response type follows the URL guard automatically (e.g. `api/v2/*` → XML), with a per-request override
- Cleanup hooks (`onSuccessFunction`, `onErrorFunction`, `always`) that can never change the response
- Exception guard that returns JSON instead of Laravel's HTML error pages, registered automatically
- Artisan generator for custom guards that registers itself
- Optional `requiresToken` middleware for Sanctum bearer tokens
- Optional OTP helper (cache-based, with attempt limits, lockout, and resend debounce)

## Requirements

- PHP 8.2+
- Laravel 11, 12, or 13
- [Laravel Sanctum](https://laravel.com/docs/sanctum) (only needed for the token middleware; your `User` model must use `Laravel\Sanctum\HasApiTokens`)

## Installation

```bash
composer require ikongdev/laravel-rest-api
```

Set up the essential components, such as `routes/api.php` and `config/restapi.php`:

```bash
php artisan restapi:install
```

## Quick start (builder style)

```php
<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreProductRequest;
use IkongDev\RestApi\ApiResponse;
use IkongDev\RestApi\Status\Created;

class ProductController extends Controller
{
    public function store(StoreProductRequest $r)
    {
        return ApiResponse::make($r)
            ->process(function ($request) {
                $product = $request->user()->products()->create(
                    $request->validated()
                );

                return new Created('stored', [
                    'product' => $product,
                ]);
            })
            ->send();
    }
}
```

Response (`201`):

```json
{
  "status": "success",
  "message": "stored",
  "data": {
    "product": { "id": 1, "name": "Coffee Beans", "price": 450 }
  }
}
```

## Response format

Successful responses expose `data`. Failing responses expose `errors` instead.

```json
{
  "status": "fail",
  "message": "The given data was invalid.",
  "errors": {
    "name": ["The name field is required."]
  }
}
```

## Controller style

Extend `ApiController` and return your result. The package wraps it for you and keeps the same response format.

```php
use IkongDev\RestApi\Http\Controller\ApiController;
use IkongDev\RestApi\Status\NotFound;
use IkongDev\RestApi\Status\OK;

class ProductController extends ApiController
{
    public function index()
    {
        return Product::all();                        // 200 OK
    }

    public function show($id)
    {
        $product = Product::find($id);

        return $product
            ? new OK('found', ['product' => $product])
            : new NotFound('Product not found.');
    }

    public function store(StoreProductRequest $r)     // validated before your code runs
    {
        return Product::create($r->validated());      // 201 Created
    }
}
```

Routes work as usual, including `Route::apiResource('products', ProductController::class)`.

Generate one:

```bash
php artisan make:restapi-controller ProductController
```

### What you can return

| You return                                  | You get                              |
| ------------------------------------------- | ------------------------------------ |
| A status (`OK`, `Created`, `Fail`, ...)     | Used as is                           |
| An array, model, collection or API resource | `Created` in `store`, otherwise `OK` |
| `null`                                      | The same, with empty `data`          |
| A redirect, download or any raw `Response`  | Passed through untouched             |

The default status comes from the method name. If you create records in a method with another name, say so explicitly:

```php
public function register(RegisterRequest $r)
{
    return new Created(data: User::create($r->validated())->toArray());
}
```

### What you can type-hint

Laravel resolves controller arguments as usual:

```php
use IkongDev\RestApi\Helper\Header;
use IkongDev\RestApi\Helper\Parameter;

public function update(UpdateProductRequest $r, Parameter $p, Header $h, $id)
```

- `Request` / `FormRequest`: the request (a FormRequest validates before your method runs)
- `Parameter` / `Header`: query values and headers (`/products?id=1` gives `$p->id`)
- Route placeholders: by name (`products/{id}` gives `$id`)
- `ApiResponse`: the builder, for hooks and logging (see below)

> Untyped arguments are **not** matched by name like in `process()`. Type-hint `Parameter $params`, don't write a bare `$params`.

### Validation

Use a `FormRequest` or `$request->validate([...])` at the top of the method. A failure throws a `ValidationException`, which the [exception guard](#json-exception-guard) turns into a `422` response.

`$response->validate()` has no effect in controller style: the builder's own validation is off here.

### Hooks and logging

Inject `ApiResponse` and register hooks **before** the `return`:

```php
public function store(StoreProductRequest $r, ApiResponse $response)
{
    $response->onSuccessFunction(fn ($status) => Mail::to(...)->send(...))
             ->log(config('app.debug'));

    return Product::create($r->validated());
}
```

Hooks do not run if validation fails or if your method throws.

### Errors

In the builder, anything thrown inside `process()` is caught, runs your hooks, and becomes a `ServerError`. In controller style, exceptions go to Laravel's exception handler. The [exception guard](#json-exception-guard) still formats them, but hooks don't run.

### Limits

Automatic wrapping only works in classes that extend `ApiController`. In a closure route, use the builder:

```php
Route::get('/uri', fn () => ApiResponse::make()->process(new OK('ok'))->send());
```

## Status classes

Each status carries its own HTTP code.

| Class          | Code | Use it when                                 |
| -------------- | ---- | ------------------------------------------- |
| `Success`      | 200  | The request worked                          |
| `OK`           | 200  | Same as `Success`, using the HTTP name      |
| `Created`      | 201  | A new record was made                       |
| `NoContent`    | 204  | It worked and there is nothing to send back |
| `Fail`         | 400  | A business rule failed                      |
| `Bad`          | 400  | The request is malformed                    |
| `Unauthorized` | 401  | The user is not authenticated               |
| `Forbidden`    | 403  | The user is not allowed to do this          |
| `NotFound`     | 404  | The resource does not exist                 |
| `Missing`      | 404  | Same code as `NotFound`, message "Missing"  |
| `NotAllowed`   | 405  | Wrong HTTP method                           |
| `Conflict`     | 409  | The request clashes with existing data      |
| `Validation`   | 422  | Validation failed                           |
| `RateLimit`    | 429  | Too many requests                           |
| `ServerError`  | 500  | Something broke on the server               |

A `204` response has no body, so clients never see its message.

Every status takes an optional message and an optional array of data (or errors):

```php
new OK();                                          // default message
new Created('stored', ['product' => $product]);
new Conflict(data: ['slot' => ['Already booked.']]);
```

Need a different code? Override it:

```php
return (new Fail('Payment required.'))->setStatus(402);
```

## Validation

Pass rules with `validate()`. If validation fails, `process()` is skipped and a `Fail` response is returned.

```php
return ApiResponse::make($request)
    ->validate([
        'name'  => 'required|string|max:100',
        'price' => 'required|numeric|min:0',
    ])
    ->process(fn ($request) => new OK('ok'))
    ->send();
```

Using a `FormRequest`? Its own `rules()` run first, as usual. If you also call `validate()`, the rules are merged and **`validate()` wins per field**.

> In controller style, validate with a `FormRequest` or `$request->validate()` instead. See [Controller style](#controller-style).

## Parameters and headers

`process()` can pass your closure three values:

| Argument   | Contains                       |
| ---------- | ------------------------------ |
| `$request` | The current request            |
| `$params`  | The values from `parameters()` |
| `$headers` | The values from `headers()`    |

Ask only for what you need, by name:

```php
->process(function ($request, $headers) {
    // uses both request and header data
})
```

Or by type, whatever the variable is called:

```php
->process(function (Request $data) {})
->process(function (Header $h) {})
->process(function (Parameter $p) {})
```

These names also work:

| Name                    | Data        |
| ----------------------- | ----------- |
| `$request`              | `Request`   |
| `$params`, `$parameter` | `Parameter` |
| `$header`, `$headers`   | `Header`    |

Declare what you expect with `parameters()` and `headers()`. A plain value is a key-only entry (created as `null` if missing); a key/value pair sets the value.

```php
->parameters(['user', 'locale' => 'en'])
->headers(['X-Store-Id'])
```

## Hooks

Hooks are for side effects such as cleanup, notifications, and rollbacks. They receive the final status object.

| Method                         | Runs when                     | Typical use               |
| ------------------------------ | ----------------------------- | ------------------------- |
| `onSuccessFunction($callback)` | The result is a success       | Send email, issue token   |
| `onErrorFunction($callback)`   | The result is a failure       | Roll back, alert          |
| `always($callback)`            | Last, no matter what happened | `Auth::logout()`, cleanup |

```php
return ApiResponse::make($r)
    ->process(fn ($request) => new Created('stored'))
    ->onSuccessFunction(fn ($status) => Mail::to($user)->send(new ProductCreated()))
    ->onErrorFunction(fn ($status) => DB::rollBack())
    ->always(fn ($status) => Auth::logout())
    ->send();
```

> **Hooks never change your response.** If a hook throws, the error is logged and the original status is still returned.

## Error handling

**You don't need `try/catch` inside `process()`.** If your code throws, the package catches it, runs your hooks, and returns a `ServerError` (`500`).

```php
return ApiResponse::make($request)
    ->process(function ($request) {
        $order = Order::create($request->all());
        $this->chargeCard($order);

        return new OK('paid', ['order' => $order]);
    })
    ->onErrorFunction(fn ($status) => DB::rollBack())  // runs if anything above throws
    ->always(fn ($status) => Log::info('done'))        // runs last, always
    ->send();
```

When `process()` throws:

1. The error and stack trace are logged as `critical`.
2. `onErrorFunction` runs.
3. `always` runs.
4. The client receives a `ServerError` (`500`).

With `APP_DEBUG=true`, the response contains the real exception message. Otherwise, the client only sees a generic message. `onSuccessFunction` does **not** run.

### When to still use `try/catch`

Only when you want a specific status instead of a generic 500:

```php
->process(function ($request) {
    try {
        $this->chargeCard($request);
    } catch (PaymentDeclinedException $e) {
        return new Fail('Payment declined.');   // still triggers onErrorFunction
    }

    return new OK('paid');
})
```

> Don't catch an exception and then ignore it. If you swallow it and return a success, `onErrorFunction` won't run.

If `process()` is given a closure, it must return a `Status`. Anything else is treated as a server error.

## Logging

```php
->log()          // enable
->log(false)     // disable (default)
```

Each status decides how it logs itself. `Success`, for example, writes its message and data with `Log::info`. Logging failures are caught and never affect the response.

## Response types

The output format is chosen in this order:

1. A type set in your code: `->responseType(...)` or `->toResponse(...)`
2. The client's `Accept` header
3. The `$responseType` of the [guard](#custom-guard) whose prefix matches the URL
4. `ResponseType::JSON`

| Client sends                            | Client gets               |
| --------------------------------------- | ------------------------- |
| `Accept: application/json`              | JSON                      |
| `Accept: application/xml` or `text/xml` | XML                       |
| `Accept: text/plain`                    | The message only          |
| `Accept: */*` or nothing                | The guard's type, or JSON |

Clients don't have to send the header. Without it, they get what your guard declares.

> A browser opening a URL directly usually lists `application/xml` in `Accept`, so it receives XML. Use Postman or another API client to choose the format.

```php
use IkongDev\RestApi\Enum\ResponseType;

->responseType(ResponseType::XML)
```

| Type                   | Output                                   |
| ---------------------- | ---------------------------------------- |
| `ResponseType::JSON`   | JSON response (default)                  |
| `ResponseType::String` | The JSON payload as a plain string       |
| `ResponseType::XML`    | XML with `Content-Type: application/xml` |
| `ResponseType::Plain`  | Plain text, message only                 |

### Forcing a type in a controller

Return the status to respect the client's choice. Call `toResponse()` to force one format:

```php
return new OK(data: $data);                                        // client, guard, then JSON
return (new OK(data: $data))->toResponse(ResponseType::JSON);      // always JSON
```

`toResponse()` without an argument is also JSON. In an `ApiController`, a finished response passes through untouched, so `ApiResponse` hooks and logging don't run for it.

A forced type only applies when your method reaches that line. If it throws (validation, 404, server error), the guard formats the error using the `Accept` header, or its own type.

## JSON exception guard

By default, Laravel returns HTML error pages for things like 404s. This package's service provider registers an API guard automatically, so requests to `api` and `api/*` get a structured response instead.

| Exception                 | Response                                        |
| ------------------------- | ----------------------------------------------- |
| `ValidationException`     | `Validation` (`422`, or the exception's status) |
| `AuthenticationException` | `Unauthorized` (`401`)                          |
| HTTP 400                  | `Bad`                                           |
| HTTP 401                  | `Unauthorized`                                  |
| HTTP 403                  | `Forbidden` (includes authorization failures)   |
| HTTP 404                  | `NotFound`                                      |
| HTTP 405                  | `NotAllowed`                                    |
| HTTP 409                  | `Conflict`                                      |
| HTTP 429                  | `RateLimit`                                     |
| Other 4xx                 | `Fail`, keeping the original code               |
| Other 5xx                 | `ServerError`, keeping the original code        |
| Anything else             | `ServerError` (`500`)                           |

This applies to `abort()` calls too. Exception details are only included when `APP_DEBUG=true`.

### Custom guard

Need a different prefix or output format? Extend `GuardResponse`. A guard does two things for every request whose URL matches its prefix:

- It formats **exceptions** in the guard's response type.
- It sets the **default response type** for `ApiResponse`.

The client's `Accept` header takes priority over both.

#### Generate one with Artisan

```bash
php artisan make:restapi-guard V2Guard --prefix=api/v2 --type=XML
```

| Option            | Description                              | Default |
| ----------------- | ---------------------------------------- | ------- |
| `--prefix` / `-p` | URL prefix the guard covers              | `api`   |
| `--type` / `-t`   | `JSON`, `XML`, `String` or `Plain`       | `JSON`  |
| `--force`         | Overwrite the guard if it already exists |         |

The class is created in `app/Guards` and registered for you in two places:

- `bootstrap/app.php`, inside `withExceptions()`, so exceptions use the guard.
- `AppServiceProvider::boot()`, so `ApiResponse` picks up the guard's response type.

If a file can't be edited automatically, the command prints the line to add manually.

#### Or write it yourself

```php
<?php

namespace App\Guards;

use IkongDev\RestApi\Enum\ResponseType;
use IkongDev\RestApi\Guards\GuardResponse;

class V2Guard extends GuardResponse
{
    protected ?string $guard = 'api/v2';

    protected ResponseType $responseType = ResponseType::XML;
}
```

Routes in `routes/api.php` are under the `api` prefix by default, so a `v2` group ends up at `api/v2`:

```php
Route::controller(YourController::class)
    ->prefix('v2')
    ->group(function () {
        // routes
    });
```

Then register it in two places.

`bootstrap/app.php`:

```php
use App\Guards\V2Guard;
use Illuminate\Foundation\Configuration\Exceptions;

->withExceptions(function (Exceptions $exceptions) {
    (new V2Guard())->parse($exceptions);
})
```

`app/Providers/AppServiceProvider.php`:

```php
use App\Guards\V2Guard;
use IkongDev\RestApi\Guards\GuardResponse;

public function boot(): void
{
    GuardResponse::register(V2Guard::class);
}
```

#### How the default response type works

```php
// GET /api/v2/products with no Accept header  → guard matches, XML
return ApiResponse::make($request)
    ->process(fn () => new OK('ok'))
    ->send();

// same URL, but this request opts out → JSON
return ApiResponse::make($request)
    ->responseType(ResponseType::JSON)
    ->process(fn () => new OK('ok'))
    ->send();
```

- **Matching is by URL, not by controller.** `'api/v2'` matches `api/v2` and `api/v2/*`.
- **The first match wins.** Register more specific prefixes (`api/v2/admin`) before broader ones (`api/v2`). The generator adds each new guard at the top of `boot()`, so the newest guard is checked first.
- **No match means JSON**, unless the `Accept` header asks for something else.

To change how errors are formatted, override one of these `protected` methods: `toStatus()`, `validation()`, `httpError()`, `serverError()` or `details()`. Each status method returns a `Status`.

## Token middleware

Protect routes with Sanctum bearer tokens using the `requiresToken` middleware. It is only registered when Sanctum is installed.

```php
Route::controller(ProductController::class)
    ->prefix('products')
    ->middleware('requiresToken')
    ->group(function () {
        Route::post('/', 'store');
    });
```

If the token is valid, its owner becomes the request user, so `$request->user()` works. If it is missing, invalid, or expired, an `Unauthorized` response is returned and your controller never runs.

```
Authorization: Bearer 1|xxxxxxxxxxxxxxxx
```

Expiry follows your Sanctum settings: set `expiration` (in minutes) in `config/sanctum.php`, or give a token its own `expires_at`. By default Sanctum tokens never expire.

To log out, delete the token that was sent:

```php
use Laravel\Sanctum\PersonalAccessToken;

PersonalAccessToken::findToken($request->bearerToken())?->delete();
```

Setup (skip anything you've already done):

1. Install Sanctum and run its migrations. `php artisan install:api` does both.
2. Add the trait to your `User` model:

```php
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens;
}
```

The exception guard works without any of this. Only `requiresToken` needs Sanctum.

## OTP helper

A cache-based one-time password helper for email verification and two-step login. OTPs are stored hashed, expire automatically, and are locked after too many wrong attempts.

```php
use IkongDev\RestApi\Auth\OTP;

$otp = OTP::make($email)
    ->duration(300)   // OTP lifetime in seconds (min 30)
    ->attempts(5)     // wrong tries before lockout (min 1)
    ->lock(600)       // lockout length in seconds (min 30)
    ->interval(60);   // minimum seconds between sends (0 disables)

$otp->send();
```

`send()` quietly does nothing if the email is locked or a code was sent too recently, so check `isLocked()` and `isDebounced()` first if you want to tell the user.

### Before you use it

- **Mail configured:** the `MAIL_*` values in your `.env`.
- **A queue worker running**, or `QUEUE_CONNECTION=sync`. The default email is queued.
- **A cache driver other than `array`:** file, Redis, or database all work.

### Verifying a code

```php
use IkongDev\RestApi\Auth\Enums\OTPStatus;

$otp = OTP::make($email);

return match ($otp->try($code)) {   // or: OTP::attempt($email, $code)
    OTPStatus::Confirmed => new OK('Verified'),
    OTPStatus::Invalid   => new Fail('Incorrect code', ['attempts' => $otp->remainingAttempts()]),
    OTPStatus::Missing   => new Fail('Code expired'),
    OTPStatus::Locked    => new Forbidden('Too many attempts', ['duration' => $otp->remainingLockSeconds()]),
};
```

| `OTPStatus` | Meaning                                    |
| ----------- | ------------------------------------------ |
| `Confirmed` | Correct code (the OTP is cleared)          |
| `Invalid`   | Wrong code, attempts remain                |
| `Missing`   | No active code (never sent, or expired)    |
| `Locked`    | Too many wrong attempts, or already locked |

### Methods

| Method                                                | Description                                    |
| ----------------------------------------------------- | ---------------------------------------------- |
| `OTP::make($email)`                                   | Start a helper for an email (case-insensitive) |
| `duration()` / `attempts()` / `lock()` / `interval()` | Configure, chainable                           |
| `send()`                                              | Generate, store, and email a 6-digit code      |
| `try($code)`                                          | Verify a code, returns `OTPStatus`             |
| `OTP::attempt($email, $code)`                         | Static version of `try()`                      |
| `exists()`                                            | Is there an active code?                       |
| `isLocked()`                                          | Is the email locked?                           |
| `isDebounced()`                                       | Was a code sent too recently?                  |
| `remainingAttempts()`                                 | Tries left before lockout                      |
| `remainingLockSeconds()`                              | Seconds until unlock                           |
| `remainingDebounceSeconds()`                          | Seconds until another send is allowed          |
| `unlockAt()`                                          | Unlock time as a `Carbon`, or `null`           |
| `clear($includeLock = true)`                          | Remove the stored code (and the lock)          |

### Customizing the email

`OTP::send()` uses a mailable and HTML template that ship with the package.

**Change the template only.** Point `MAIL_TEMPLATE` at your own Blade view:

```env
MAIL_TEMPLATE="mail.otp"
```

Your view receives `$otp` and `$expiresInMinutes`:

```blade
<p>Your code is <strong>{{ $otp }}</strong>. It expires in {{ $expiresInMinutes }} minutes.</p>
```

To start from the default look, publish the package's template and edit it:

```bash
php artisan vendor:publish --tag=restapi-views
```

**Change the whole mailable.** Publish the config and set your own class:

```bash
php artisan vendor:publish --tag=restapi-config
```

```php
// config/restapi.php
'otp' => [
    'mailable' => \App\Mail\MyOtpMail::class,
],
```

Your mailable's constructor receives `(string $otp, int $expiresInMinutes)`.

> The default mailable implements `ShouldQueue`, so make sure a queue worker is running, or set `QUEUE_CONNECTION=sync`.

### Example: two-step login

```php
public function login(Request $request)
{
    return ApiResponse::make($request)
        ->validate([
            'email'    => 'required|email',
            'password' => 'required|string',
        ])
        ->process(function ($request) {
            $otp = OTP::make($request->email)->attempts(5)->lock(300)->duration(300);

            if ($otp->isLocked()) {
                return new Forbidden('Account lockout', [
                    'duration' => $otp->remainingLockSeconds(),
                ]);
            }

            if (! Auth::attempt($request->only(['email', 'password']))) {
                return new Fail('Invalid credentials');
            }

            $otp->send();

            return new OK('OTP sent', ['email' => $request->email]);
        })
        ->always(fn () => Auth::logout())
        ->send();
}

public function verifyOtp(Request $request)
{
    return ApiResponse::make($request)
        ->validate([
            'email' => 'required|email',
            'otp'   => 'required|string|size:6',
        ])
        ->process(function ($request) {
            $otp = OTP::make($request->email);

            return match ($otp->try($request->otp)) {
                OTPStatus::Locked    => new Forbidden('Account lockout', ['duration' => $otp->remainingLockSeconds()]),
                OTPStatus::Invalid   => new Fail('Incorrect OTP', ['attempts' => $otp->remainingAttempts()]),
                OTPStatus::Missing   => new Fail('OTP expired'),
                OTPStatus::Confirmed => $this->issueToken($request->email),
            };
        })
        ->send();
}
```

Here `issueToken()` is your own method that returns a status containing a Sanctum token, which the client then sends as a bearer token to routes using `requiresToken`.

## Artisan commands

| Command                                           | Description                                                   |
| ------------------------------------------------- | ------------------------------------------------------------- |
| `php artisan restapi:install`                     | Set up `routes/api.php` and `config/restapi.php`              |
| `php artisan make:restapi-controller Name`        | Generate a controller ([Controller style](#controller-style)) |
| `php artisan make:restapi-guard Name [-p] [-t]`   | Generate and register a guard ([Custom guard](#custom-guard)) |
| `php artisan vendor:publish --tag=restapi-config` | Publish `config/restapi.php`                                  |
| `php artisan vendor:publish --tag=restapi-views`  | Publish the OTP email template                                |

## API reference

### `ApiResponse`

| Method                                   | Description                                                              |
| ---------------------------------------- | ------------------------------------------------------------------------ |
| `make($request = null)`                  | Start a new builder. The response type defaults to the matching guard's  |
| `validate(array $rules)`                 | Add validation rules                                                     |
| `useValidation(bool $validation = true)` | Turn the builder's `validate()` check on or off (off in `ApiController`) |
| `parameters(array $params)`              | Declare parameters passed to `process()`                                 |
| `headers(array $headers)`                | Declare headers passed to `process()`                                    |
| `process($closure or $status)`           | Your logic, or a ready-made status                                       |
| `onSuccessFunction(callable)`            | Hook that runs on success                                                |
| `onErrorFunction(callable)`              | Hook that runs on failure                                                |
| `always(callable)`                       | Hook that always runs last                                               |
| `responseType(ResponseType)`             | Set the output format, overriding the guard default                      |
| `log(bool $log = true)`                  | Enable or disable logging                                                |
| `send()`                                 | Run everything and return the response                                   |

### `GuardResponse`

| Member                                   | Description                                                      |
| ---------------------------------------- | ---------------------------------------------------------------- |
| `protected ?string $guard`               | URL prefix the guard covers                                      |
| `protected ResponseType $responseType`   | Format for this guard's exceptions and the `ApiResponse` default |
| `GuardResponse::register(string $class)` | Make a guard's response type available to `ApiResponse`          |
| `parse(Exceptions $exceptions)`          | Hook the guard's exception handling into `bootstrap/app.php`     |

## Testing

```bash
composer test
```

## License

> [MIT](https://github.com/Ikong217/laravel-rest-api?tab=MIT-1-ov-file)
