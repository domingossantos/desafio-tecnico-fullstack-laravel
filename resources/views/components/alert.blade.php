@props(['type' => 'error'])

<div {{ $attributes->class([
    'rounded-md border px-4 py-3 text-sm',
    'border-red-200 bg-red-50 text-red-800' => $type === 'error',
    'border-green-200 bg-green-50 text-green-800' => $type === 'success',
    'border-blue-200 bg-blue-50 text-blue-800' => $type === 'info',
])->merge(['role' => 'alert']) }}>
    {{ $slot }}
</div>
