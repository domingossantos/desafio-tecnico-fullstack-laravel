<x-layouts.app title="Entrar">
    <form method="POST" action="{{ route('login') }}" class="card narrow">
        @csrf
        <h1>Entrar</h1>
        <label>E-mail <input type="email" name="email" value="{{ old('email') }}" required autofocus></label>
        @error('email') <p class="error">{{ $message }}</p> @enderror
        <label>Senha <input type="password" name="password" required></label>
        @error('password') <p class="error">{{ $message }}</p> @enderror
        <label class="inline"><input type="checkbox" name="remember"> Manter conectado</label>
        <button>Entrar</button>
        <p><a href="{{ route('register') }}">Criar conta</a></p>
    </form>
</x-layouts.app>
