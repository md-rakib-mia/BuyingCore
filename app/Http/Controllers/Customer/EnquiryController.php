<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Http\Requests\EnquiryRequest;
use App\Models\Enquiry;
use App\Services\EnquiryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * A buyer's own enquiries. Every lookup goes through Enquiry::forCustomer(), so another buyer's
 * number is a 404. No cost sheet or sample comment is ever loaded here.
 */
class EnquiryController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');

        $enquiries = Enquiry::query()->forCustomer($request->user())
            ->withCount('styles')
            ->status(is_string($status) ? $status : null)
            ->latest('id')->paginate(10)->withQueryString();

        return view('customer.enquiries.index', ['enquiries' => $enquiries, 'status' => $status, 'statuses' => Enquiry::LABELS]);
    }

    public function create(): View
    {
        $this->authorize('create', Enquiry::class);

        return view('customer.enquiries.create');
    }

    public function store(EnquiryRequest $request, EnquiryService $enquiries): RedirectResponse
    {
        $user = $request->user();
        $enquiry = $enquiries->create($user, $request->validated(), $user, Enquiry::SOURCE_PORTAL);

        return redirect()->route('customer.enquiries.show', ['enquiryNumber' => $enquiry->enquiry_number])
            ->with('success', "Enquiry {$enquiry->enquiry_number} sent. Our merchandising team will get back to you.");
    }

    public function show(Request $request, string $enquiryNumber): View
    {
        $enquiry = $this->find($request, $enquiryNumber);
        $this->authorize('view', $enquiry);

        $enquiry->load([
            'styles',
            'quotations' => fn ($q) => $q->visibleToCustomer()->with('items')->latest('id'),
        ]);

        return view('customer.enquiries.show', [
            'enquiry' => $enquiry,
            'canWithdraw' => $request->user()->can('close', $enquiry),
        ]);
    }

    public function withdraw(Request $request, string $enquiryNumber, EnquiryService $enquiries): RedirectResponse
    {
        $enquiry = $this->find($request, $enquiryNumber);
        $this->authorize('close', $enquiry);

        $enquiries->close($enquiry, 'Withdrawn by the buyer', $request->user());

        return redirect()->route('customer.enquiries.show', ['enquiryNumber' => $enquiry->enquiry_number])
            ->with('success', 'Your enquiry was withdrawn.');
    }

    private function find(Request $request, string $enquiryNumber): Enquiry
    {
        return Enquiry::query()->forCustomer($request->user())->where('enquiry_number', $enquiryNumber)->firstOrFail();
    }
}
