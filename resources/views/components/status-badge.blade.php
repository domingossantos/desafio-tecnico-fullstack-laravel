@props(['status'])

@php
    $color = match ($status) {
        \App\Enums\RequestStatus::Draft => 'zinc',
        \App\Enums\RequestStatus::Pending => 'amber',
        \App\Enums\RequestStatus::Processing => 'blue',
        \App\Enums\RequestStatus::Processed => 'green',
        \App\Enums\RequestStatus::Failed => 'red',
    };
@endphp

<flux:badge :color="$color" size="sm" {{ $attributes }}>{{ $status->label() }}</flux:badge>
