<?php

namespace IkongDev\RestApi\Status;

use Illuminate\Support\Facades\Log;
use Override;

class NotAllowed extends Status
{
    protected string $status = 'fail';
    protected string $message = 'Method not allowed';
    protected int $code = 405;

    #[Override]
    public function log(): void
    {
        Log::warning($this->message, $this->data);
    }
}