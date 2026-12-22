<?php

namespace IkongDev\RestApi\Status;

class Missing extends NotFound
{
    protected string $message = 'Missing';
}