@include('lavero-admin-analytics::partials.styles')
@include('lavero-admin-analytics::partials.nav', ['active' => 'sources'])

<div class="card anl-card mb-3">
    <div class="card-header">
        <h5 class="card-title">
            <i class="icon-magic text-primary"></i>{{ trans('lavero-admin-analytics::analytics.quick_add_models_title') }}
        </h5>
        <span class="small text-muted">{{ trans('lavero-admin-analytics::analytics.quick_add_models_desc') }}</span>
    </div>
    <div class="card-body">
        <div class="d-flex flex-wrap gap-2">
            @foreach($models as $m)
                <a href="{{ route('analytics.sources.create', ['model' => $m['class']]) }}"
                   class="btn btn-sm btn-outline-primary d-inline-flex align-items-center gap-2">
                    <i class="icon-plus"></i>
                    <span class="fw-semibold">{{ $m['name'] }}</span>
                    <span class="badge anl-badge-neutral">{{ $m['table'] }}</span>
                </a>
            @endforeach
        </div>
    </div>
</div>
