@extends('layouts.app')

@section('title', 'Terms & Conditions')
@section('description', 'The terms that apply to bulk orders, payments, delivery, cancellation and privacy at BuyingCore.')

@section('content')
@php($company = \App\Models\Setting::get('company_name', 'BuyingCore'))
<div class="row justify-content-center">
    <div class="col-12 col-lg-9">
        <div class="alert alert-warning" role="alert">
            <strong>Template notice.</strong> This page is a plain-language template, not legal advice. The business owner must review
            and adapt it with a qualified lawyer before the site goes live.
        </div>

        <h1 class="h3 mb-1">Terms &amp; Conditions</h1>
        <p class="text-muted small mb-4">Last updated: [date to be set when the owner approves this text]</p>

        <div class="bc-card p-3 p-md-4">
            <h2 class="h5">1. About these terms</h2>
            <p>These terms apply when you create an account with {{ $company }} ("we", "us") or place an order through this website. By creating an account you confirm that you have read and accepted them.</p>

            <h2 class="h5 mt-4">2. Your account</h2>
            <p>You must give correct information when you register and keep your password private. You are responsible for activity under your account. Tell us at once if you think someone else has used it. We may suspend an account that is used in a way that breaks these terms.</p>

            <h2 class="h5 mt-4">3. Bulk orders and minimum quantity</h2>
            <p>We sell in bulk. The current minimum order quantity is {{ number_format($moq) }} pieces for each order line. Orders below the minimum cannot be placed. We may change the minimum from time to time; the minimum shown when you place the order is the one that applies to that order.</p>
            <p>Product photos and descriptions are a guide. Colors can look different on different screens. Prices are shown in Bangladeshi Taka (BDT) and may change before you place an order, but not after we have accepted it.</p>

            <h2 class="h5 mt-4">4. Payments</h2>
            <p>After your order is accepted we issue an invoice. Payment is due as stated on the invoice. Payments are recorded against the invoice and your invoice shows what is paid and what is still due. We may delay production or dispatch while a payment that was agreed in advance is outstanding.</p>

            <h2 class="h5 mt-4">5. Delivery</h2>
            <p>Delivery dates are estimates. We will give you a tracking code when goods are dispatched, and you can follow the status on our tracking page. Large orders may be delivered in more than one shipment. Please check the goods when they arrive and tell us promptly about any shortage or damage.</p>

            <h2 class="h5 mt-4">6. Cancellation</h2>
            <p>You may cancel an order only before production has started. Once production has started, the goods are made specially for you and the order cannot be cancelled through the website. If you need a change after that point, contact us and we will tell you what is possible.</p>

            <h2 class="h5 mt-4">7. Privacy</h2>
            <p>We collect your name, email address, mobile number, delivery address and order details so that we can run your account, make and deliver your goods, issue invoices and contact you about your order. We do not sell your personal information. Anyone with only a tracking code can see the order status and shipment dates, but not your address, phone number or prices.</p>
            <p>We keep records for as long as we need them for business, accounting and legal reasons. You can ask us to correct your details at any time.</p>

            <h2 class="h5 mt-4">8. Liability</h2>
            <p>To the extent the law allows, we are not responsible for losses that we could not reasonably foresee, or for delays caused by events outside our control. Nothing in these terms limits any right you have by law.</p>

            <h2 class="h5 mt-4">9. Changes to these terms</h2>
            <p>We may update these terms. The date at the top shows when they were last changed. Continuing to use the site after a change means you accept the new terms.</p>

            <h2 class="h5 mt-4">10. Contact</h2>
            <p class="mb-0">Questions about these terms? Sign in and send us a message from your account, or contact {{ $company }} using the details on your invoice.</p>
        </div>

        <p class="mt-3 small">
            <a href="{{ route('home') }}">Back to home</a>
        </p>
    </div>
</div>
@endsection
