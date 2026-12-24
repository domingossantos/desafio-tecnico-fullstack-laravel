<x-layouts.app title="Criar conta">
    <form method="POST" action="{{ route('register') }}" class="card narrow">
        @csrf
        <h1>Criar conta</h1>
        <label>Nome <input name="name" value="{{ old('name') }}" required autofocus></label>
        @error('name') <p class="error">{{ $message }}</p> @enderror
        <label>E-mail <input type="email" name="email" value="{{ old('email') }}" required></label>
        @error('email') <p class="error">{{ $message }}</p> @enderror
        <label>Senha (mínimo 8 caracteres) <input type="password" name="password" required></label>
        @error('password') <p class="error">{{ $message }}</p> @enderror
        <label>Confirme a senha <input type="password" name="password_confirmation" required></label>
        <button>Cadastrar</button>
        <p><a href="{{ route('login') }}">Já tenho conta</a></p>
    </form>
</x-layouts.app>
