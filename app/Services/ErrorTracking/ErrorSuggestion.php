<?php

namespace App\Services\ErrorTracking;

/**
 * Immutable bilingual diagnostic remediation recommendation produced by ErrorAdvisor.
 */
final readonly class ErrorSuggestion
{
    /**
     * @param  array<int, string>  $steps
     */
    public function __construct(
        public string $ruleCode,
        public string $confidence,
        public string $title,
        public string $probableCause,
        public array $steps,
        public string $verification,
        public ?string $relatedRouteLabel = null,
        public ?string $relatedRouteUrl = null,
    ) {}

    public function confidenceTone(): string
    {
        return match ($this->confidence) {
            'high' => 'success',
            'medium' => 'warning',
            default => 'gray',
        };
    }
}
