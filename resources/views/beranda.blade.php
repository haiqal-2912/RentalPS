@extends('layout.app')
@section('title', 'Home - PsOne')

@section('content')
    @if (auth()->user()->role === 'kasir')
        @include('layout.card')
        @livewire('dashboard-kasir-component')
    @else
        {{-- Pelanggan: langsung melihat Live Slot Board --}}
        @livewire('jadwal-slot-component')
    @endif
@endsection
