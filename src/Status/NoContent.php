<?php

namespace IkongDev\RestApi\Status;

class NoContent extends Success
{
    protected string $message = 'Process Successful';
    protected int $code = 204;
}