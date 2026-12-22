<?php
namespace IkongDev\RestApi\Status;

use Illuminate\Support\Facades\Log;

class Success extends Status
{
    protected string $status = 'success';
    protected string $message = 'Successful';
    protected int $code      = 200;

    public function log(): void
    {
        Log::info($this->message, $this->data);
    }
}
