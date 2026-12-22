{{-- Order status pill in the legacy theme's colours. --}}
@php($class = ['pending' => 'pending', 'paid' => 'paid', 'processing' => 'processing', 'success' => 'completed', 'refunded' => 'refund'][$status->value] ?? 'canceled')
<span class="status-{{ $class }}">{{ $status->label() }}</span>
