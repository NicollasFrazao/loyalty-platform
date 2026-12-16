<x-layouts.back-office :title="__('back-office.title.purchases')" :acting="$acting">
    <form method="POST" action="{{ route('back-office.purchases.store', $acting->company->id->value) }}">
        @csrf
        @foreach (['phone' => 'tel', 'reference' => 'text', 'amount' => 'text'] as $field => $type)
            <label for="{{ $field }}">{{ __('back-office.fields.'.$field) }}</label>
            <input id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ old($field) }}" @if ($field === 'amount') inputmode="decimal" @endif required>
            @error($field)<p class="error">{{ $message }}</p>@enderror
        @endforeach
        <button type="submit">{{ __('back-office.actions.record_purchase') }}</button>
    </form>
</x-layouts.back-office>
