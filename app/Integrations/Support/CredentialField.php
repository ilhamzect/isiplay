<?php

namespace App\Integrations\Support;

/** One input in a provider's credential form (installer + Settings). */
final class CredentialField
{
    public function __construct(
        public readonly string $key,
        public readonly string $label,
        public readonly string $type = 'text', // text | password | secret_text (multi-line secret, e.g. a PEM key) | select | url
        public readonly bool $required = true,
        public readonly array $options = [],
        public readonly ?string $help = null, // short hint under the input
    ) {}
}
