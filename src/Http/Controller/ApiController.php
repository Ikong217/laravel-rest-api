<?php

namespace IkongDev\RestApi\Http\Controller;

use IkongDev\RestApi\ApiResponse;
use IkongDev\RestApi\Status\Created;
use IkongDev\RestApi\Status\OK;
use IkongDev\RestApi\Status\Status;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Routing\Controller;
use JsonSerializable;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

abstract class ApiController extends Controller
{
    public function callAction($method, $parameters)
    {
        $response = ApiResponse::make()
            ->useValidation(validate: false); // the controller handles validation

        app()->instance(ApiResponse::class, $response);

        $result = parent::callAction($method, $parameters);

        // redirects, downloads, etc. pass through untouched
        if ($result instanceof SymfonyResponse) {
            return $result;
        }

        $status = $result instanceof Status
            ? $result
            : $this->defaultStatus($method, $result);

        return $response->process($status)->send();
    }

    private function defaultStatus(string $method, mixed $result): Status
    {
        $data = $this->toData($result);

        return match ($method) {
            'store' => new Created(data: $data),
            default => new OK(data: $data),
        };
    }

    private function toData(mixed $result): array
    {
        return match (true) {
            $result instanceof Arrayable => $result->toArray(),
            $result instanceof JsonSerializable => (array) $result->jsonSerialize(),
            default => (array) $result, // null becomes []
        };
    }
}