<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\EnquiryRequest;
use App\Models\Enquiry;
use App\Models\Sample;
use App\Models\Supplier;
use App\Models\User;
use App\Services\EnquiryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Staff side of enquiries. The portal has its own controller; both use EnquiryService. */
class EnquiryController extends Controller
{
    public function index(Request $request): View
    {
        $this->authorize('viewAny', Enquiry::class);

        $search = trim((string) $request->query('q', ''));

        $enquiries = Enquiry::query()
            ->with('customer:id,name')
            ->withCount('styles')
            ->status($request->query('status'))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('enquiry_number', 'like', '%'.addcslashes($search, '%_\\').'%')
                ->orWhere('title', 'like', '%'.addcslashes($search, '%_\\').'%')))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.enquiries.index', ['enquiries' => $enquiries, 'search' => $search]);
    }

    public function create(Request $request): View
    {
        $this->authorize('create', Enquiry::class);

        return view('admin.enquiries.form', [
            'enquiry' => new Enquiry,
            'customers' => $this->customers(),
            'selectedCustomer' => $request->integer('customer') ?: null,
            'styleRows' => [],
        ]);
    }

    public function store(EnquiryRequest $request, EnquiryService $enquiries): RedirectResponse
    {
        $data = $request->validated();
        $customer = User::query()->customers()->find((int) ($data['customer_id'] ?? 0));

        if ($customer === null) {
            throw ValidationException::withMessages(['customer_id' => 'Choose a customer.']);
        }

        $enquiry = $enquiries->create($customer, $data, $request->user(), Enquiry::SOURCE_STAFF);

        return redirect()->route('admin.enquiries.show', $enquiry)->with('success', 'Enquiry '.$enquiry->enquiry_number.' created.');
    }

    public function show(Enquiry $enquiry): View
    {
        $this->authorize('view', $enquiry);

        $enquiry->load([
            'customer', 'creator',
            'styles.costing.items', 'styles.costing.assignedFactory', 'styles.samples.assignedFactory',
            'quotations.items',
        ]);

        return view('admin.enquiries.show', [
            'enquiry' => $enquiry,
            'factories' => Supplier::query()->factories()->active()->orderBy('name')->get(['id', 'name']),
            'sampleTypes' => Sample::TYPE_LABELS,
        ]);
    }

    public function edit(Enquiry $enquiry): View
    {
        $this->authorize('update', $enquiry);

        return view('admin.enquiries.form', [
            'enquiry' => $enquiry,
            'customers' => collect(),
            'selectedCustomer' => $enquiry->customer_id,
            'styleRows' => [],
        ]);
    }

    public function update(EnquiryRequest $request, Enquiry $enquiry, EnquiryService $enquiries): RedirectResponse
    {
        $enquiries->update($enquiry, $request->validated(), $request->user());

        return redirect()->route('admin.enquiries.show', $enquiry)->with('success', 'Enquiry updated.');
    }

    public function review(Request $request, Enquiry $enquiry, EnquiryService $enquiries): RedirectResponse
    {
        $this->authorize('manage', $enquiry);

        $enquiries->markInReview($enquiry, $request->user());

        return back()->with('success', 'Enquiry marked as in review.');
    }

    public function close(Request $request, Enquiry $enquiry, EnquiryService $enquiries): RedirectResponse
    {
        $this->authorize('close', $enquiry);

        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $enquiries->close($enquiry, $data['reason'], $request->user());

        return back()->with('success', 'Enquiry closed.');
    }

    /** @return \Illuminate\Support\Collection<int, User> */
    private function customers()
    {
        return User::query()->customers()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']);
    }
}
