@props(['mensaje'])

<section {{ $attributes->class('egr__vacio') }}>
    <i class="fas fa-lock"></i>
    <h2>La caja está cerrada</h2>
    <p>{{ $mensaje }}</p>
    <form action="{{ route('dashboard') }}" method="get">
        <button type="submit" class="egr__btn">Ir al inicio</button>
    </form>
</section>
