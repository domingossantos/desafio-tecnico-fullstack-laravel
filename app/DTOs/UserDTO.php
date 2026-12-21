<?php

namespace App\DTOs;

readonly class UserDTO
{
    public function __construct(
        public mixed $name,
        public mixed $email,
        public mixed $cpf,
        public mixed $password,
        public mixed $created_at,
        public mixed $updated_at,
        public mixed $perPage
    ){}

    public static function fromArray(array $data): self{
        return new self(
            name: $data['name'] ?? null,
            email: $data['email'] ?? null,
            cpf: isset($data['cpf']) && is_scalar($data['cpf'])
                ? preg_replace('/\D/', '', (string) $data['cpf']) // guarda só os dígitos
                : null,
            password: $data['password'] ?? null,
            created_at: $data['created_at'] ?? null,
            updated_at: $data['updated_at'] ?? null,
            perPage: $data['perPage'] ?? null
        );
    }

    public function toArray(): array{
        return [
            'name' => $this->name,
            'email' => $this->email,
            'cpf' => $this->cpf,
            'password' => $this->password,
        ];
    }
}
