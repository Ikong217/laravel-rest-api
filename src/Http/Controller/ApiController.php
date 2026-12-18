<?php

namespace IkongDev\RestApi\Http\Controller;

use IkongDev\RestApi\ApiResponse;
use IkongDev\RestApi\Status\Fail;
use IkongDev\RestApi\Status\Status;
use IkongDev\RestApi\Status\Success;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Routing\Controller;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

abstract class ApiController extends Controller
{
    public function callAction($method, $parameters)
    {
        $res = ApiResponse::make();
        app()->instance(ApiResponse::class, $res);

        try {
            $result = parent::callAction($method, $parameters);
        } catch (ValidationException $e) {
            $result = new Fail('validation fails', $e->errors());
        }

        try {
            $result = parent::callAction($method, $parameters);
        } catch (ValidationException $e) {
            // FormRequest or $request->validate() failed
            $result = new Fail('validation fails', $e->errors());
        }

        // redirects, downloads, etc. pass through untouched
        if ($result instanceof SymfonyResponse) {
            return $result;
        }

        if (! $result instanceof Status) {
            $result = new Success('Success', match (true) {
                $result instanceof Arrayable => $result->toArray(),
                is_array($result) => $result,
                default => (array) $result, // null becomes []
            });
        }

        return $res->process($result)
            ->useValidation(validate: false) //ignores validation, let controller do it
            ->send();
    }
}