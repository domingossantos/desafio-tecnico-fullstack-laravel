@props([
    'sidebar' => false,
])

@if($sidebar)
    <flux:sidebar.brand name="Reembolsos" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-indigo-500 text-white">
            <flux:icon.receipt-refund class="size-5" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand name="Reembolsos" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-8 items-center justify-center rounded-md bg-indigo-500 text-white">
            <flux:icon.receipt-refund class="size-5" />
        </x-slot>
    </flux:brand>
@endif
