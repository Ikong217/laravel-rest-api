<?php

namespace IkongDev\RestApi\Tests\Fixtures;

use IkongDev\RestApi\Http\Controller\ApiController;
use IkongDev\RestApi\Status\Success;
use Illuminate\Http\Request;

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

    public function store(Request $request)
    {
        return $request->all();
    }
}