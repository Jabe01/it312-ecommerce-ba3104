@extends('layouts.app')

@section('title', 'Payment')

@section('content')
@php
    $isPaid = $payment->status === \App\Modules\Payments\Models\Payment::PAID;
    $statusStyles = match ($payment->status) {
        \App\Modules\Payments\Models\Payment::PAID => 'bg-green-100 text-green-800',
        \App\Modules\Payments\Models\Payment::FAILED => 'bg-red-100 text-red-800',
        default => 'bg-yellow-100 text-yellow-800',
    };
@endphp

<div class="max-w-xl mx-auto bg-white rounded shadow p-8 text-center">
    <div class="mx-auto w-14 h-14 rounded-full grid place-items-center {{ $isPaid ? 'bg-green-100 text-green-700' : 'bg-yellow-100 text-yellow-700' }}">
        @if ($isPaid)
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M20 6 9 17l-5-5" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg>
        @else
            <svg width="26" height="26" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="2"/><path d="M12 7v5l3 2" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>
        @endif
    </div>

    <h1 class="text-2xl font-bold mt-4">{{ $isPaid ? 'Payment received' : 'Payment is being confirmed' }}</h1>
    <p class="text-gray-600 mt-2">Order <strong>{{ $payment->order->number() }}</strong></p>

    <dl class="mt-6 grid grid-cols-2 gap-3 text-sm text-left bg-gray-50 rounded p-4">
        <dt class="text-gray-500">Order number</dt>
        <dd class="text-right font-medium">{{ $payment->order->number() }}</dd>

        <dt class="text-gray-500">Payment status</dt>
        <dd class="text-right">
            <span class="inline-block px-2 py-0.5 rounded-full text-xs font-semibold {{ $statusStyles }}">{{ $payment->status }}</span>
        </dd>

        <dt class="text-gray-500">Amount</dt>
        <dd class="text-right font-medium">₱{{ number_format($payment->amount, 2) }}</dd>
    </dl>

    @unless ($isPaid)
        <p class="text-sm text-gray-600 mt-4">We are still waiting for the payment gateway to confirm this payment. This page updates once the confirmation arrives.</p>
    @endunless

    <div class="mt-6 flex justify-center gap-3">
        <a href="{{ route('orders.index') }}" class="bg-gray-900 text-white rounded px-4 py-2 text-sm">My orders</a>
        <a href="{{ route('catalog.index') }}" class="border rounded px-4 py-2 text-sm">Continue shopping</a>
        @if ($payment->status === \App\Modules\Payments\Models\Payment::PENDING && $payment->method === 'online' && $payment->order->status === \App\Modules\Orders\Models\Order::PENDING)
            <form method="POST" action="{{ route('payments.retry', $payment) }}">
                @csrf
                <button class="border rounded px-4 py-2 text-sm hover:bg-gray-100">Pay again</button>
            </form>
        @endif
    </div>
</div>
@endsection
