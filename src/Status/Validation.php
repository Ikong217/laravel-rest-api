<?php

namespace IkongDev\RestApi\Status;

use Illuminate\Support\Facades\Log;
use Override;

class Validation extends Status
{
    protected string $status = 'fail';
    protected string $message = 'Validation Failed';
    protected int $code = 422;

    #[Override]
    public function log(): void
    {
        Log::notice($this->message, $this->data);
    }
}