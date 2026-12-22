<?php

namespace IkongDev\RestApi\Status;

class Bad extends Fail
{
    protected string $message = 'Bad request';
}