{{-- Photos (camera on phones) or PDFs for an order. $id keeps two of these on one page apart. --}}
@php($fileError = $errors->first('files') ?: $errors->first('files.*'))
<label for="{{ $id }}" class="text-sm font-medium">{{ $label }}</label>
<input type="file" id="{{ $id }}" name="files[]" multiple accept="image/jpeg,image/png,image/webp,application/pdf" data-photos
    class="mt-1 block w-full rounded-lg border bg-white p-2 text-sm text-ink focus:border-board focus:ring-board {{ $fileError ? 'border-reorder' : 'border-steel' }}" aria-describedby="{{ $id }}-hint{{ $fileError ? ' '.$id.'-error' : '' }}" @if ($fileError) aria-invalid="true" @endif>
<p id="{{ $id }}-hint" class="mt-1 text-sm text-steel">Photos or PDFs, up to 5 MB each.</p>
@if ($fileError)<p id="{{ $id }}-error" class="mt-1 text-sm font-medium text-reorder">{{ $fileError }}</p>@endif
