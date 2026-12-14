@php
    use App\Enums\ContentStage;
    use App\Filament\Dashboard\Resources\ContentItems\ContentItemResource;
@endphp

{{-- Built from Filament's own components, so it is styled (light and dark) without a theme rebuild. --}}
<x-filament-panels::page>
    <label class="flex items-center gap-2 text-sm">
        <x-filament::input.checkbox wire:model.live="onlyMine" />
        Hanya tugas saya
    </label>

    <div class="flex items-start gap-4 pb-4" style="overflow-x: auto">
        @foreach (ContentStage::cases() as $stage)
            @php($items = $this->columns->get($stage->value, collect()))

            <div wire:key="column-{{ $stage->value }}" style="width: 18rem; flex-shrink: 0">
                <x-filament::section compact secondary :heading="$stage->getLabel()">
                    <x-slot name="afterHeader">
                        <x-filament::badge :color="$stage->getColor()">{{ $items->count() }}</x-filament::badge>
                    </x-slot>

                    <div
                        x-sortable
                        x-sortable-group="content-board"
                        data-sortable-animation-duration="150"
                        x-on:add.stop="$wire.moveItem(Number($event.item.getAttribute('x-sortable-item')), @js($stage->value))"
                        class="flex flex-col gap-2"
                        style="min-height: 4rem"
                    >
                        @foreach ($items as $item)
                            <div
                                wire:key="card-{{ $item->id }}"
                                x-sortable-item="{{ $item->id }}"
                                x-sortable-handle
                                style="cursor: grab"
                            >
                                <x-filament::section compact>
                                    <x-filament::link
                                        :href="ContentItemResource::getUrl('edit', ['record' => $item])"
                                        color="gray"
                                        weight="medium"
                                    >{{ $item->title }}</x-filament::link>

                                    <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                        {{ $item->pic->name }} · {{ $item->deadline->translatedFormat('d M H:i') }}
                                    </p>

                                    @if ($item->deadline->isPast() && ! $stage->needsApproval())
                                        <x-filament::badge color="danger" size="sm" class="mt-2 w-fit">Lewat deadline</x-filament::badge>
                                    @elseif ($item->isApprovalOverdue())
                                        <x-filament::badge color="danger" size="sm" class="mt-2 w-fit">Lewat SLA</x-filament::badge>
                                    @endif
                                </x-filament::section>
                            </div>
                        @endforeach
                    </div>
                </x-filament::section>
            </div>
        @endforeach
    </div>
</x-filament-panels::page>
