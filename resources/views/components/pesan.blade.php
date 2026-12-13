@if (session('status'))
    <div class="alert b" role="status">{{ session('status') }}</div>
@endif
@if (session('galat'))
    <div class="alert r" role="alert">{{ session('galat') }}</div>
@endif
@if ($errors->any())
    <div class="alert r" role="alert">{{ $errors->first() }}</div>
@endif
