@php($company = $acting->company->id->value)
<x-layouts.back-office :title="__('back-office.title.staff')" :acting="$acting">
    <ul>
        @foreach ($staff as $assignment)
            @php($member = $assignment->member)
            <li>
                <span>{{ $member->profile->name->value }} · {{ $member->profile->email->value }} · {{ __('back-office.roles.'.$assignment->role->value) }}</span>
                @if ($acting->assignment->role->canManageStaff())
                    <form method="POST" action="{{ route('back-office.staff.update', [$company, $member->id->value]) }}">
                        @csrf
                        @method('PATCH')
                        <label for="role-{{ $member->id->value }}">{{ __('back-office.fields.role') }}</label>
                        <select id="role-{{ $member->id->value }}" name="role">
                            @foreach (\App\Domain\Tenancy\Role::cases() as $role)
                                <option value="{{ $role->value }}" @selected($assignment->role === $role)>{{ __('back-office.roles.'.$role->value) }}</option>
                            @endforeach
                        </select>
                        <button type="submit" aria-label="{{ __('back-office.actions.change_role') }} {{ $member->profile->name->value }}">{{ __('back-office.actions.change_role') }}</button>
                    </form>
                @endif
                @if ($acting->assignment->role->canManageStaff() && $member->id->value !== $acting->assignment->member->id->value)
                    <form method="POST" action="{{ route('back-office.staff.destroy', [$company, $member->id->value]) }}">
                        @csrf
                        @method('DELETE')
                        <button type="submit" aria-label="{{ __('back-office.actions.remove') }} {{ $member->profile->name->value }}">{{ __('back-office.actions.remove') }}</button>
                    </form>
                @endif
            </li>
        @endforeach
    </ul>
    @if ($acting->assignment->role->canManageStaff())
        <form method="POST" action="{{ route('back-office.staff.store', $company) }}">
            @csrf
            @foreach (['name' => 'text', 'email' => 'email', 'password' => 'password', 'password_confirmation' => 'password'] as $field => $type)
                <label for="{{ $field }}">{{ __('back-office.fields.'.$field) }}</label>
                <input id="{{ $field }}" name="{{ $field }}" type="{{ $type }}" value="{{ $type === 'password' ? '' : old($field) }}" required>
                @error($field)<p class="error">{{ $message }}</p>@enderror
            @endforeach
            <label for="role">{{ __('back-office.fields.role') }}</label>
            <select id="role" name="role">
                @foreach (\App\Domain\Tenancy\Role::cases() as $role)
                    <option value="{{ $role->value }}" @selected(old('role') === $role->value)>{{ __('back-office.roles.'.$role->value) }}</option>
                @endforeach
            </select>
            <button type="submit">{{ __('back-office.actions.add') }}</button>
        </form>
    @endif
</x-layouts.back-office>
