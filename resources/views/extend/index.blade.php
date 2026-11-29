@extends(auth()->check() ? 'layout.app' : 'layout.public')
@section('title', 'Cek Status Extend - PsOne')

@section('content')
    @livewire('extend-component', ['playstation' => $playstation])
@endsection
