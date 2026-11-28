{{-- Screenshots for a new ticket or a reply: pick up to three images, see their names, take one off again. --}}
<div class="sh-uploads">
    <label class="sh-pick">
        <x-filament::icon icon="tabler-paperclip" class="sh-file-icon" />
        <span>{{ $t('attach') }}</span>
        <input type="file" class="sh-hidden" wire:model="{{ $field }}" multiple accept="{{ $accept }}">
    </label>
    <span class="sh-hint" wire:loading.remove wire:target="{{ $field }}">{{ $t('attach_help', ['count' => \Simplify\Hosting\Services\Tickets::FILES, 'size' => intdiv(\Simplify\Hosting\Services\Tickets::FILE_KB, 1024)]) }}</span>
    <span class="sh-hint" wire:loading wire:target="{{ $field }}">{{ $t('uploading') }}</span>
    @foreach ($files as $index => $file)
        <span class="sh-chip" wire:key="{{ $field }}-{{ $index }}">
            {{ method_exists($file, 'getClientOriginalName') ? $file->getClientOriginalName() : $t('attachments') }}
            <button type="button" wire:click="removeUpload('{{ $field }}', {{ $index }})" aria-label="{{ $t('remove') }}"><x-filament::icon icon="tabler-x" class="sh-file-icon" /></button>
        </span>
    @endforeach
</div>
@error($field) <p class="sh-error">{{ $message }}</p> @enderror
@error($field.'.*') <p class="sh-error">{{ $message }}</p> @enderror
