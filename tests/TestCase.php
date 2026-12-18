<?php

namespace IkongDev\RestApi\Tests;

use IkongDev\RestApi\ApiResponseServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app)
    {
        return [ApiResponseServiceProvider::class];
    }
}