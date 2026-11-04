@props(['label', 'name', 'type' => 'text', 'hint' => null, 'value' => null, 'autocomplete' => null, 'inputmode' => null, 'maxlength' => null])

@if($type === 'file')
<label class="pg-field pg-upload {{ $errors->has($name) ? 'has-err' : '' }}">
  {{ $label }}
  <span class="pg-upload__zone">
    <span class="pg-upload__icon" aria-hidden="true">↑</span>
    <span class="pg-upload__text"><b data-file>Choose a file</b><small data-hint>or drag it here</small></span>
    <span class="pg-upload__btn">Browse</span>
    <input type="file" name="{{ $name }}" {{ $attributes }}>
  </span>
  @if($hint)<small>{{ $hint }}</small>@endif
  @error($name)<span class="err">{{ $message }}</span>@enderror
</label>
@else
<label class="pg-field {{ $errors->has($name) ? 'has-err' : '' }}">
  {{ $label }}
  <input type="{{ $type }}" name="{{ $name }}" @if($type !== 'password') value="{{ old($name, $value) }}" @endif
         @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif
         @if($inputmode) inputmode="{{ $inputmode }}" @endif
         @if($maxlength) maxlength="{{ $maxlength }}" @endif
         {{ $attributes }}>
  @if($hint)<small>{{ $hint }}</small>@endif
  @error($name)<span class="err">{{ $message }}</span>@enderror
</label>
@endif
