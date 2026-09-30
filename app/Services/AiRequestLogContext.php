<?php
declare(strict_types=1);
namespace App\Services;

/** Only allowlisted, content-free provider metadata may enter the request log. */
final class AiRequestLogContext
{
    public ?int $httpStatus = null;
    private array $tokens = ['input_tokens'=>null, 'output_tokens'=>null, 'total_tokens'=>null];

    public function response(array $response): void
    {
        $usage = is_array($response['usage'] ?? null) ? $response['usage'] : [];
        foreach (['input_tokens'=>'prompt_tokens', 'output_tokens'=>'completion_tokens', 'total_tokens'=>'total_tokens'] as $field=>$alias) {
            $value = $usage[$field] ?? $usage[$alias] ?? null;
            $this->tokens[$field] = is_int($value) && $value >= 0 ? $value : null;
        }
    }

    public function metadata(): array
    {
        return ['http_status'=>$this->httpStatus !== null && $this->httpStatus >= 100 && $this->httpStatus <= 599 ? $this->httpStatus : null] + $this->tokens;
    }
}
