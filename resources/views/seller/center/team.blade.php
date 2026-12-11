@extends('seller.center.layout')
@section('title', 'Team')

@section('content')
@php $card = 'background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;padding:20px;display:flex;flex-direction:column;gap:12px;max-width:760px'; @endphp
<div style="{{ $card }}">
  <b style="font-size:16px">People who help run your store</b>
  <span style="font-size:13px;color:#4B5563;line-height:1.5">Each person signs in with their own account and sees only what their role opens. Payouts, bank details, fees, settings and this page stay yours alone.</span>
  @forelse($members as $m)
    <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;border-top:1px solid #F3F4F6;padding-top:10px">
      <span style="flex:1 1 200px;display:flex;flex-direction:column"><b>{{ $m->user?->name }}</b><small style="color:#6B7280">{{ $m->user?->email }}</small></span>
      <form method="POST" action="{{ route('seller.team.update', $m) }}" style="display:flex;gap:6px">@csrf @method('PATCH')
        <select name="role" aria-label="Role" onchange="this.form.submit()" style="height:38px;border-radius:10px;border:1px solid #D1D5DB;padding:0 10px">
          @foreach(\App\Models\SellerMember::ROLES as $k => $label)<option value="{{ $k }}" @selected($m->role === $k)>{{ strtok($label, ':') }}</option>@endforeach
        </select>
      </form>
      <form method="POST" action="{{ route('seller.team.destroy', $m) }}" onsubmit="return confirm('Remove this person from your team?')">@csrf @method('DELETE')<button class="pg-btn ghost sm" type="submit" style="color:#B91C1C">Remove</button></form>
    </div>
  @empty
    <span style="font-size:14px;color:#6B7280">Nobody yet.</span>
  @endforelse
</div>
<form method="POST" action="{{ route('seller.team.store') }}" data-once style="margin-top:16px;{{ $card }}">@csrf
  <b style="font-size:16px">Add a team member</b>
  <x-pg.field label="Their account email" name="email" type="email" required />
  <fieldset style="border:0;padding:0;margin:0;display:flex;flex-direction:column;gap:8px">
    <legend style="font-weight:700;font-size:14px;margin-bottom:6px">Role</legend>
    @foreach(\App\Models\SellerMember::ROLES as $k => $label)
      <label style="display:flex;gap:8px;align-items:center;font-size:14px"><input type="radio" name="role" value="{{ $k }}" @checked(old('role', 'orders') === $k)> {{ $label }}</label>
    @endforeach
  </fieldset>
  <button class="pg-btn" type="submit" style="align-self:flex-start">Add to team</button>
</form>
@endsection
