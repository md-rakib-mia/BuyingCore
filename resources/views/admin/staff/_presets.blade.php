<div class="mb-3">
    <div class="small text-muted mb-1">Start from a job preset, then adjust the ticks if needed:</div>
    <div class="d-flex flex-wrap gap-2">
        @foreach (\App\Support\RolePresets::forForm() as $key => $preset)
            <button type="button" class="btn btn-sm btn-outline-secondary" data-permission-preset='@json($preset['permissions'])'>{{ $preset['label'] }}</button>
        @endforeach
        <button type="button" class="btn btn-sm btn-outline-secondary" data-permission-preset='[]'>Clear all</button>
    </div>
</div>
