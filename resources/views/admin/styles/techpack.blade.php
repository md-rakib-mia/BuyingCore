@extends('layouts.admin')

@section('title', 'Tech pack & BOM: '.$style->name)
@section('heading', 'Tech pack & BOM: '.$style->name)

@section('content')
    <div class="mb-3 d-flex flex-wrap gap-2">
        <a href="{{ route('admin.enquiries.show', $enquiry) }}" class="btn btn-sm btn-outline-secondary">Back to {{ $enquiry->enquiry_number }}</a>
        <a href="{{ route('admin.costings.edit', $style) }}" class="btn btn-sm btn-outline-primary">Cost sheet</a>
    </div>

    @if ($locked)
        <div class="alert alert-warning small">This enquiry is {{ strtolower($enquiry->statusLabel()) }}, so files and the BOM can be read but not changed.</div>
    @endif

    <div class="bc-card mb-3">
        <div class="card-header-bc">Files <span class="text-muted small">(internal; the buyer never sees them)</span></div>
        <div class="table-responsive">
            <table class="table table-bc mb-0 align-middle" style="min-width: 560px">
                <thead><tr><th>File</th><th>Kind</th><th>Size</th><th>Added</th><th></th></tr></thead>
                <tbody>
                @forelse ($files as $f)
                    <tr>
                        <td class="text-break">{{ $f->original_name }}</td>
                        <td>{{ $f->kindLabel() }}</td>
                        <td class="text-nowrap">{{ $f->sizeText() }}</td>
                        <td class="small text-nowrap">{{ $f->created_at->format('d M Y') }}<br><span class="text-muted">{{ $f->uploader?->name }}</span></td>
                        <td class="text-end text-nowrap">
                            <a href="{{ route('admin.techpack.download', $f) }}" class="btn btn-sm btn-outline-primary">Download</a>
                            @unless ($locked)
                                <form method="POST" action="{{ route('admin.techpack.delete', $f) }}" class="d-inline" data-confirm="Delete this file? This cannot be undone.">@csrf @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger">Delete</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-3">No files yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @unless ($locked)
            <form method="POST" action="{{ route('admin.techpack.upload', $style) }}" enctype="multipart/form-data" class="p-3 border-top row g-2 align-items-end">
                @csrf
                <div class="col-12 col-md-4">
                    <label for="f-kind" class="form-label">Kind</label>
                    <select id="f-kind" name="kind" class="form-select @error('kind') is-invalid @enderror">
                        @foreach (\App\Models\StyleFile::KINDS as $k => $label)<option value="{{ $k }}" @selected(old('kind') === $k)>{{ $label }}</option>@endforeach
                    </select>
                    @error('kind')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-12 col-md-5">
                    <label for="f-file" class="form-label">File</label>
                    <input id="f-file" type="file" name="file" class="form-control @error('file') is-invalid @enderror" accept=".pdf,.png,.jpg,.jpeg,.xlsx,.docx" required>
                    @error('file')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                </div>
                <div class="col-12 col-md-3"><button class="btn btn-primary w-100">Upload</button></div>
                <div class="col-12 form-text">PDF, PNG, JPG, XLSX or DOCX, up to 10 MB each, at most 15 files per style.</div>
            </form>
        @endunless
    </div>

    <form method="POST" action="{{ route('admin.techpack.bom', $style) }}">
        @csrf
        @method('PUT')
        @php $lineErrors = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'lines'))->flatten()->unique()->all(); @endphp
        @if ($lineErrors !== [])
            <div class="alert alert-danger"><ul class="mb-0">@foreach ($lineErrors as $message)<li>{{ $message }}</li>@endforeach</ul></div>
        @endif

        <div class="bc-card mb-3">
            <div class="card-header-bc">Bill of materials (per finished piece)</div>
            <div class="px-3 pt-2 small text-muted">
                Cost per piece = consumption x (1 + wastage %) x unit price, rounded to the paisa on each line. Prices are in BDT per unit.
                Leave unused rows empty.
            </div>
            <div class="table-responsive">
                <table class="table table-bc mb-0 align-middle" style="min-width: 900px">
                    <thead><tr><th style="width:150px">Category</th><th style="min-width:200px">Material</th><th style="width:100px">Unit</th><th style="width:110px">Per piece</th><th style="width:100px">Wastage %</th><th style="width:120px">Unit price</th><th class="text-end" style="width:110px">Cost / pc</th></tr></thead>
                    <tbody>
                    @foreach ($rows as $i => $row)
                        @php $saved = $style->bomLines->values()[$i] ?? null; @endphp
                        <tr>
                            <td>
                                <select name="lines[{{ $i }}][category]" class="form-select form-select-sm" aria-label="Category, line {{ $i + 1 }}" @disabled($locked)>
                                    @foreach (\App\Services\BomService::CATEGORIES as $c)<option value="{{ $c }}" @selected(($row['category'] ?? '') === $c)>{{ \App\Models\Costing::CATEGORIES[$c] }}</option>@endforeach
                                </select>
                            </td>
                            <td>
                                <input name="lines[{{ $i }}][description]" value="{{ $row['description'] ?? '' }}" maxlength="150" class="form-control form-control-sm @error('lines.'.$i.'.description') is-invalid @enderror" aria-label="Material, line {{ $i + 1 }}" @disabled($locked)>
                                @error('lines.'.$i.'.description')<div class="invalid-feedback d-block small">{{ $message }}</div>@enderror
                            </td>
                            <td>
                                <select name="lines[{{ $i }}][unit]" class="form-select form-select-sm" aria-label="Unit, line {{ $i + 1 }}" @disabled($locked)>
                                    @foreach (\App\Services\BomService::UNITS as $u => $label)<option value="{{ $u }}" @selected(($row['unit'] ?? 'kg') === $u)>{{ $u }}</option>@endforeach
                                </select>
                            </td>
                            @foreach (['consumption', 'wastage_percent', 'unit_price'] as $f)
                                <td>
                                    <input name="lines[{{ $i }}][{{ $f }}]" value="{{ $row[$f] ?? '' }}" inputmode="decimal" maxlength="9" class="form-control form-control-sm @error('lines.'.$i.'.'.$f) is-invalid @enderror" aria-label="{{ $f }}, line {{ $i + 1 }}" @disabled($locked)>
                                    @error('lines.'.$i.'.'.$f)<div class="invalid-feedback d-block small">{{ $message }}</div>@enderror
                                </td>
                            @endforeach
                            <td class="text-end text-nowrap">{{ $saved && ! is_array(old('lines')) ? $lineCosts[$saved->id] : '' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                        @foreach (\App\Services\BomService::CATEGORIES as $c)
                            @if ($totals[$c] > 0)<tr><td colspan="6" class="text-end small text-muted">{{ \App\Models\Costing::CATEGORIES[$c] }}</td><td class="text-end">{{ \App\Support\Money::fromMinor($totals[$c]) }}</td></tr>@endif
                        @endforeach
                        <tr class="fw-bold"><td colspan="6" class="text-end">Material cost per piece (saved BOM)</td><td class="text-end">{{ \App\Support\Money::fromMinor($totals['total']) }}</td></tr>
                    </tfoot>
                </table>
            </div>
        </div>

        @unless ($locked)
            <div class="d-flex flex-wrap gap-2 mb-4">
                <button class="btn btn-primary">Save BOM</button>
                <a href="{{ route('admin.enquiries.show', $enquiry) }}" class="btn btn-outline-secondary">Cancel</a>
            </div>
        @endunless
    </form>
@endsection
