<div class="sheet overflow-x-auto">
    <table {{ $attributes->class('l') }}>
        @isset($head)
            <thead><tr>{{ $head }}</tr></thead>
        @endisset
        <tbody>{{ $slot }}</tbody>
    </table>
</div>
