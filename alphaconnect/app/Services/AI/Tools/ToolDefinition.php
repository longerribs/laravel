<?php

namespace App\Services\AI\Tools;

final readonly class ToolDefinition
{
    public function __construct(
        public string $name,
        public string $description,
        public string $label,
        public array $parameters,
        public string $phase = 'a',
        public int $maxRows = 25,
        public string $timeoutClass = 'fast',
        public bool $requiresLiveRouter = false,
        public array $allowedRoles = ['owner', 'admin', 'billing', 'network', 'support', 'viewer'],
        public string $riskTier = 'R0',
    ) {
    }

    public function toGeminiDeclaration(): array
    {
        $properties = [];
        foreach (($this->parameters['properties'] ?? []) as $key => $spec) {
            $prop = [
                'type' => $spec['type'] ?? 'string',
                'description' => $spec['description'] ?? '',
            ];
            if (isset($spec['enum'])) {
                $prop['enum'] = array_values($spec['enum']);
            }
            $properties[$key] = $prop;
        }

        $schema = [
            'type' => 'object',
            'properties' => $properties ?: new \stdClass(),
        ];

        $required = $this->parameters['required'] ?? [];
        if ($required !== []) {
            $schema['required'] = array_values($required);
        }

        return [
            'name' => $this->name,
            'description' => $this->description,
            'parameters' => $schema,
        ];
    }
}

