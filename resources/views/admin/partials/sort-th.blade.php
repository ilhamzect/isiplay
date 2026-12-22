{{-- Sortable header for a server-paged table: @include('admin.partials.sort-th', ['key' => 'total', 'label' => 'Total', 'class' => 'num']) --}}
@php
    $default = $default ?? false;
    $active = request('sort') === $key || ($default && ! request('sort'));
    $dir = $active ? (request('dir') ?: ($defaultDir ?? 'desc')) : null;
    $next = $active && $dir === 'desc' ? 'asc' : ($active ? 'desc' : ($firstDir ?? 'asc'));
@endphp
<th class="sortable {{ $class ?? '' }}" @if ($active) aria-sort="{{ $dir === 'asc' ? 'ascending' : 'descending' }}" @endif>
    <a class="th-link" href="{{ request()->fullUrlWithQuery(['sort' => $key, 'dir' => $next, 'page' => null]) }}">{{ $label }}</a>
</th>
