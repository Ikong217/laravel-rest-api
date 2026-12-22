<?php

namespace IkongDev\RestApi\Status;

use Illuminate\Support\Facades\Log;
use Override;

class RateLimit extends Status
{
    protected string $status = 'fail';
    protected string $message = 'Too many requests';
    protected int $code = 429;

    #[Override]
    public function log(): void
    {
        Log::warning($this->message, $this->data);
    }
}