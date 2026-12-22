<?php

namespace IkongDev\RestApi\Guards;

use IkongDev\RestApi\Enum\ResponseType;
use IkongDev\RestApi\Status\Bad;
use IkongDev\RestApi\Status\Conflict;
use IkongDev\RestApi\Status\Fail;
use IkongDev\RestApi\Status\Forbidden;
use IkongDev\RestApi\Status\NotAllowed;
use IkongDev\RestApi\Status\NotFound;
use IkongDev\RestApi\Status\RateLimit;
use IkongDev\RestApi\Status\ServerError;
use IkongDev\RestApi\Status\Status;
use IkongDev\RestApi\Status\Unauthorized;
use IkongDev\RestApi\Status\Validation;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

abstract class GuardResponse
{
    protected ?string $guard = null;

    protected ResponseType $responseType = ResponseType::JSON;

    /** @var array<class-string<GuardResponse>> */
    protected static array $registered = [];

    public static function register(string $class): void
    {
        static::$registered[$class] = $class;
    }

    public static function resolveResponseType(Request $request): ?ResponseType//here
    {
        if ($type = ResponseType::fromAccept($request)) {
            return $type;
        }

        foreach (static::$registered as $class) {
            $guard = new $class;

            if ($guard->matches($request)) {
                return $guard->getResponseType();
            }
        }

        return null;
    }

    public static function send(Status $status)
    {
        return $status->toResponse(static::defaultResponseType());
    }

    protected static function defaultResponseType(): ResponseType
    {
        return ResponseType::JSON;
    }

    public function matches(Request $request): bool
    {
        if ($this->guard === null) {
            return false;
        }

        $root = trim($this->guard, '/');

        return $request->is($root, $root.'/*');
    }

    public function getResponseType(): ResponseType
    {
        return $this->responseType;
    }

    public function parse(Exceptions $exceptions): void
    {
        
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $this->matches($request)) {
                return null;
            }
            
            $type = ResponseType::fromAccept($request) ?? $this->responseType;

            return $this->toStatus($e)->toResponse($this->responseType);
        });
    }

    protected function toStatus(Throwable $e): Status
    {
        return match (true) {
            $e instanceof ValidationException => $this->validation($e),
            $e instanceof AuthenticationException => new Unauthorized('Unauthenticated.', $this->details($e)),
            $e instanceof HttpExceptionInterface => $this->httpError($e),
            default => $this->serverError($e),
        };
    }

    protected function validation(ValidationException $e): Status
    {
        return (new Validation('The given data was invalid.', $e->errors()))
            ->setStatus($e->status);
    }

    protected function httpError(HttpExceptionInterface $e): Status
    {
        $code = $e->getStatusCode();
        $details = $this->details($e);

        return match ($code) {
            400 => new Bad(data: $details),
            401 => new Unauthorized('Unauthenticated.', $details),
            403 => new Forbidden('This action is unauthorized.', $details),
            404 => new NotFound('The requested resource was not found.', $details),
            405 => new NotAllowed(data: $details),
            409 => new Conflict(data: $details),
            429 => new RateLimit(data: $details),
            default => $code < 500
                ? (new Fail(data: $details))->setStatus($code)
                : $this->serverError($e)->setStatus($code),
        };
    }

    protected function serverError(Throwable $e): Status
    {
        $message = app()->hasDebugModeEnabled()
            ? $e->getMessage()
            : 'Something went wrong. Please try again later.';

        return new ServerError($message, $this->details($e));
    }

    protected function details(Throwable $e): array
    {
        return app()->hasDebugModeEnabled()
            ? ['exception' => $e->getMessage()]
            : [];
    }
}