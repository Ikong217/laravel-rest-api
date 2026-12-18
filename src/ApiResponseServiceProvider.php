<?php

namespace IkongDev\RestApi;

use IkongDev\RestApi\Guards\ApiGuardResponse;
use IkongDev\RestApi\Guards\GuardResponse;
use IkongDev\RestApi\Http\Controller\ApiController;
use IkongDev\RestApi\Http\Middleware\ValidateToken;
use IkongDev\RestApi\Status\Fail;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Exceptions\Handler;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;

class ApiResponseServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        // Only register token middleware if Sanctum is available
        if (class_exists(Sanctum::class)) {
            $router->aliasMiddleware('requiresToken', ValidateToken::class);
        }

        // Automatically handle API exception responses (404, 405, validation, etc.)
        $this->app->booted(function () {
            $handler = $this->app->make(ExceptionHandler::class);

            if ($handler instanceof Handler) {
                // first, so no broader renderer can shadow it
                $this->renderValidationErrors($handler);

                (new ApiGuardResponse())->parse(new Exceptions($handler));
            }
        });

        $this->loadViewsFrom(__DIR__.'/../resources/views', 'restapi');
        $this->publishes([__DIR__.'/../config/restapi.php' => config_path('restapi.php')], 'restapi-config');
        $this->publishes([__DIR__.'/../resources/views' => resource_path('views/vendor/restapi')], 'restapi-views');

        if ($this->app->runningInConsole()) {
            $this->commands([
                \IkongDev\RestApi\Console\InstallCommand::class,
                \IkongDev\RestApi\Console\MakeGuardCommand::class,
            ]);
        }
    }

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/restapi.php', 'restapi');
    }

    /**
     * FormRequest validation runs while Laravel resolves the controller's arguments,
     * before ApiController::callAction(), so a failure never reaches the builder.
     * Render it here in the package's Fail format instead.
     */
    private function renderValidationErrors(Handler $handler): void
    {
        $handler->renderable(function (ValidationException $e, Request $request) {
            $isApi = GuardResponse::resolveResponseType($request) !== null
                || $request->route()?->getController() instanceof ApiController;

            if (! $isApi) {
                return null; // not ours, let Laravel render it normally
            }

            return ApiResponse::make($request)
                ->process(new Fail('validation fails', $e->errors()))
                ->send();
        });
    }
}