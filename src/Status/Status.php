<?php
namespace IkongDev\RestApi\Status;

use IkongDev\RestApi\Enum\ResponseType;

abstract class Status
{
    protected string $status;
    protected string $message = 'Default Message';
    protected array $data;
    protected int $code = 200; // default, override per subclass

    public function __construct(?string $message = null, array $data = [])
    {
        $this->message = $message ?? $this->message;
        $this->data    = $data;
    }

    public function isSuccess(): bool
    {
        return $this->status === 'success';
    }

    public function getCode(): int
    {
        return $this->code;
    }

    public function log(): void
    {}

    public function setStatus(int $code): static
    {
        $this->code = $code;

        return $this;
    }

    public function toResponse(ResponseType $type = ResponseType::JSON)
    {
        return $type->generate($this->obtain(), $this->getCode());
    }

    /**
     * Successful responses expose "data".
     * Failing responses expose "errors" instead.
     */
    public function obtain(): array
    {
        $payload = [
            'status'  => $this->status,
            'message' => $this->message,
        ];

        $payload[$this->isSuccess() ? 'data' : 'errors'] = $this->data;

        return $payload;
    }
}
