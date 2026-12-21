<x-app-layout>
    <x-slot name="header">
        <h2 class="font-semibold text-xl text-gray-800 leading-tight">
            {{ __('Dashboard') }}
        </h2>
    </x-slot>

    <div class="py-12">
        <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 px-4 grid gap-4 sm:grid-cols-3">
            <a href="{{ route('pages.wizard.new') }}" wire:navigate class="block bg-white shadow-sm sm:rounded-lg p-6 hover:shadow-md transition">
                <h3 class="font-semibold text-gray-900">Nova solicitação</h3>
                <p class="mt-1 text-sm text-gray-500">Cadastre despesas em três etapas e envie para análise.</p>
            </a>
            <a href="{{ route('pages.reimbursements') }}" wire:navigate class="block bg-white shadow-sm sm:rounded-lg p-6 hover:shadow-md transition">
                <h3 class="font-semibold text-gray-900">Minhas solicitações</h3>
                <p class="mt-1 text-sm text-gray-500">Acompanhe o processamento, retome rascunhos e veja os resultados.</p>
            </a>
            <a href="{{ route('pages.departments') }}" wire:navigate class="block bg-white shadow-sm sm:rounded-lg p-6 hover:shadow-md transition">
                <h3 class="font-semibold text-gray-900">Departamentos</h3>
                <p class="mt-1 text-sm text-gray-500">Cadastre e mantenha os departamentos usados nas solicitações.</p>
            </a>
            @can('viewHorizon')
                <a href="{{ url('horizon') }}" class="block bg-white shadow-sm sm:rounded-lg p-6 hover:shadow-md transition">
                    <h3 class="font-semibold text-gray-900">Monitoramento das filas</h3>
                    <p class="mt-1 text-sm text-gray-500">Painel do Horizon: jobs em execução, concluídos e com falha.</p>
                </a>
            @endcan
        </div>
    </div>
</x-app-layout>
