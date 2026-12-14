@php
    use App\Enums\ContentStage;
    use App\Filament\Dashboard\Resources\ContentItems\ContentItemResource;
@endphp

<x-filament-panels::page>
    <label class="flex items-center gap-2 text-sm">
        <x-filament::input.checkbox wire:model.live="onlyMine" />
        Hanya tugas saya
    </label>

    <div class="flex gap-4 overflow-x-auto pb-4">
        @foreach (ContentStage::cases() as $stage)
            @php($items = $this->columns->get($stage->value, collect()))

            <section
                wire:key="column-{{ $stage->value }}"
                aria-label="{{ $stage->getLabel() }}"
                class="flex w-72 shrink-0 flex-col rounded-xl bg-gray-50 p-3 dark:bg-white/5"
            >
                <header class="mb-3 flex items-center justify-between gap-2">
                    <h2 class="text-sm font-semibold text-gray-950 dark:text-white">{{ $stage->getLabel() }}</h2>
                    <x-filament::badge :color="$stage->getColor()">{{ $items->count() }}</x-filament::badge>
                </header>

                <div
                    x-sortable
                    x-sortable-group="content-board"
                    data-sortable-animation-duration="150"
                    x-on:add.stop="$wire.moveItem(Number($event.item.getAttribute('x-sortable-item')), @js($stage->value))"
                    class="flex min-h-24 flex-1 flex-col gap-2"
                >
                    @foreach ($items as $item)
                        <article
                            wire:key="card-{{ $item->id }}"
                            x-sortable-item="{{ $item->id }}"
                            x-sortable-handle
                            class="cursor-grab rounded-lg bg-white p-3 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10"
                        >
                            <a
                                href="{{ ContentItemResource::getUrl('edit', ['record' => $item]) }}"
                                class="text-sm font-medium text-gray-950 hover:underline dark:text-white"
                            >{{ $item->title }}</a>

                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                {{ $item->pic->name }} · {{ $item->deadline->translatedFormat('d M H:i') }}
                            </p>

                            @if ($item->deadline->isPast() && ! $stage->needsApproval())
                                <x-filament::badge color="danger" size="sm" class="mt-2 w-fit">Lewat deadline</x-filament::badge>
                            @elseif ($item->isApprovalOverdue())
                                <x-filament::badge color="danger" size="sm" class="mt-2 w-fit">Lewat SLA</x-filament::badge>
                            @endif
                        </article>
                    @endforeach
                </div>
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
