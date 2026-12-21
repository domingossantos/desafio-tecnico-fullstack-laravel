@props(['status'])

{{-- Selo da situação. $status é uma expressão Alpine (ex.: "item.status"); precisa de label() no componente. --}}
<span {{ $attributes->merge(['class' => 'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium whitespace-nowrap']) }}
      :class="{
          'bg-gray-100 text-gray-700': {{ $status }} === 'draft',
          'bg-yellow-100 text-yellow-800': {{ $status }} === 'pending',
          'bg-blue-100 text-blue-800': {{ $status }} === 'processing',
          'bg-green-100 text-green-800': {{ $status }} === 'processed',
          'bg-red-100 text-red-800': {{ $status }} === 'failed',
      }">
    <svg x-show="['pending', 'processing'].includes({{ $status }})" class="h-3 w-3 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
    </svg>
    <span x-text="label({{ $status }})"></span>
</span>
