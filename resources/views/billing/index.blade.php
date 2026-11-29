@extends('layout.app')
@section('title', 'Billing - PsOne')

@section('content')
    @livewire('billing-component', ['transaksi' => $transaksi])
@endsection
