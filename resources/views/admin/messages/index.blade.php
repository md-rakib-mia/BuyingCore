@extends('layouts.admin')

@section('title', 'Messages')
@section('heading', 'Messages')

@section('content')
    <div class="bc-card">
        <div class="card-header-bc">Customer conversations</div>
        <div class="table-responsive">
            <table class="table table-bc table-hover mb-0">
                <thead>
                    <tr><th>Customer</th><th>Email</th><th>Last message</th><th class="text-end">Unread</th><th></th></tr>
                </thead>
                <tbody>
                    @forelse ($threads as $customer)
                        <tr>
                            <td>
                                <a href="{{ route('admin.messages.show', $customer) }}" class="fw-semibold text-decoration-none">{{ $customer->name }}</a>
                            </td>
                            <td>{{ $customer->email }}</td>
                            <td class="text-nowrap">
                                @if ($customer->messages_max_created_at)
                                    {{ \Illuminate\Support\Carbon::parse($customer->messages_max_created_at)->timezone('Asia/Dhaka')->format('d M Y, h:i A') }}
                                @endif
                            </td>
                            <td class="text-end">
                                @if ($customer->unread_count > 0)
                                    <span class="badge text-bg-warning">{{ number_format($customer->unread_count) }}</span>
                                @else
                                    <span class="text-muted">0</span>
                                @endif
                            </td>
                            <td class="text-end"><a href="{{ route('admin.messages.show', $customer) }}" class="btn btn-sm btn-outline-primary">Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-muted py-4">No customer has written yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($threads->hasPages())
            <div class="p-3 border-top">{{ $threads->links() }}</div>
        @endif
    </div>
@endsection
