<?php

namespace App\DTOs;

readonly class DepartmentDTO
{
    public function __construct(
        public mixed $name,
        public mixed $created_at,
        public mixed $updated_at,
        public mixed $perPage
    ){}

    public static function fromArray(array $data): self{
        return new self(
            name: $data['name'] ?? null,
            created_at: $data['created_at'] ?? null,
            updated_at: $data['updated_at'] ?? null,
            perPage: $data['perPage'] ?? null
        );
    }

    public function toArray(): array{
        return [
            "name" => $this->name,
        ];
    }
}
