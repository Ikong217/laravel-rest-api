<?php

namespace IkongDev\RestApi\Status;

class Created extends Success
{
    protected string $message = 'Created successfully'; 
    protected int $code = 201;
}