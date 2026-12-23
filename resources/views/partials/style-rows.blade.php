{{-- Style rows for an enquiry form. Expects $styleRows (array of old/initial values). Blank rows are dropped on save. --}}
@php
    $rows = is_array(old('styles')) ? array_values(old('styles')) : array_values($styleRows ?? []);
    $target = min(\App\Services\EnquiryService::MAX_STYLES, max(3, count($rows) + 1));

    while (count($rows) < $target) {
        $rows[] = ['name' => '', 'garment_type' => 't_shirt', 'quantity' => '', 'fabric' => '', 'colors' => '', 'size_range' => '', 'target_price' => ''];
    }
@endphp

@php
    // Rule errors from the service are numbered by filled row, so list every message once at the top as well.
    $styleErrors = collect($errors->getMessages())->filter(fn ($m, $k) => str_starts_with($k, 'styles'))->flatten()->unique()->all();
@endphp
@if ($styleErrors !== [])
    <div class="alert alert-danger mx-3 mt-3 mb-0"><ul class="mb-0">@foreach ($styleErrors as $message)<li>{{ $message }}</li>@endforeach</ul></div>
@endif

<div class="table-responsive">
    <table class="table table-bc mb-0 align-middle">
        <thead>
            <tr>
                <th style="min-width: 170px;">Style name</th>
                <th style="min-width: 150px;">Garment</th>
                <th style="width: 110px;">Quantity</th>
                <th style="min-width: 150px;">Fabric</th>
                <th style="min-width: 130px;">Colours</th>
                <th style="min-width: 110px;">Sizes</th>
                <th style="width: 130px;">Target price / pc</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $i => $row)
                <tr>
                    <td>
                        <input type="text" name="styles[{{ $i }}][name]" value="{{ $row['name'] ?? '' }}" maxlength="150" class="form-control form-control-sm @error('styles.'.$i.'.name') is-invalid @enderror" aria-label="Style name, row {{ $i + 1 }}">
                        @error('styles.'.$i.'.name')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </td>
                    <td>
                        <select name="styles[{{ $i }}][garment_type]" class="form-select form-select-sm" aria-label="Garment type, row {{ $i + 1 }}">
                            @foreach (\App\Models\Style::GARMENT_TYPES as $key => $label)
                                <option value="{{ $key }}" @selected(($row['garment_type'] ?? 't_shirt') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('styles.'.$i.'.garment_type')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </td>
                    <td>
                        <input type="text" inputmode="numeric" name="styles[{{ $i }}][quantity]" value="{{ $row['quantity'] ?? '' }}" maxlength="12" class="form-control form-control-sm @error('styles.'.$i.'.quantity') is-invalid @enderror" aria-label="Quantity, row {{ $i + 1 }}">
                        @error('styles.'.$i.'.quantity')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </td>
                    <td><input type="text" name="styles[{{ $i }}][fabric]" value="{{ $row['fabric'] ?? '' }}" maxlength="200" class="form-control form-control-sm" aria-label="Fabric, row {{ $i + 1 }}" placeholder="e.g. 180 GSM single jersey"></td>
                    <td><input type="text" name="styles[{{ $i }}][colors]" value="{{ $row['colors'] ?? '' }}" maxlength="200" class="form-control form-control-sm" aria-label="Colours, row {{ $i + 1 }}"></td>
                    <td><input type="text" name="styles[{{ $i }}][size_range]" value="{{ $row['size_range'] ?? '' }}" maxlength="100" class="form-control form-control-sm" aria-label="Sizes, row {{ $i + 1 }}" placeholder="S–XL"></td>
                    <td>
                        <input type="text" inputmode="decimal" name="styles[{{ $i }}][target_price]" value="{{ $row['target_price'] ?? '' }}" maxlength="20" class="form-control form-control-sm @error('styles.'.$i.'.target_price') is-invalid @enderror" aria-label="Target price, row {{ $i + 1 }}">
                        @error('styles.'.$i.'.target_price')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<div class="p-3 small text-muted">Leave unused rows empty. Up to {{ \App\Services\EnquiryService::MAX_STYLES }} styles. Target price is optional and in BDT.</div>
