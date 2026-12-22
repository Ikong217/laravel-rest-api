<?php

namespace IkongDev\RestApi\Status;

use Illuminate\Support\Facades\Log;
use Override;

class Conflict extends Status
{
    protected string $status = 'fail';
    protected string $message = 'Data conflict';
    protected int $code = 409;

    #[Override]
    public function log(): void
    {
        Log::warning($this->message, $this->data);
    }
}