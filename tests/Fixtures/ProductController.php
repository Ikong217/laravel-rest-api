<?php

namespace IkongDev\RestApi\Tests\Fixtures;

use IkongDev\RestApi\Http\Controller\ApiController;
use IkongDev\RestApi\Status\Success;

class ProductController extends ApiController
{
    public function index()
    {
        return ['a' => 1];
    }

    public function show($id)
    {
        return new Success('found', ['id' => $id]);
    }
}