<x-layouts.back-office :title="__('back-office.title.companies')">
    @if ($companies === [])
        <p class="muted">{{ __('back-office.no_companies') }}</p>
    @endif
    <ul>
        @foreach ($companies as $company)
            <li>
                <a href="{{ route('back-office.company', $company->id->value) }}">{{ $company->name->value }}</a>
            </li>
        @endforeach
    </ul>
</x-layouts.back-office>
