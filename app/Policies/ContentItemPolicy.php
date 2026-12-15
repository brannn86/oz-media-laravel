<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\ContentStage;
use App\Models\ContentItem;
use App\Models\User;

/**
 * Team dashboard content. Creators and designers have no Update permission but
 * may work on items where they are PIC, within the production stages.
 */
class ContentItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('ViewAny:ContentItem');
    }

    public function view(User $user, ContentItem $item): bool
    {
        return $user->can('ViewAll:ContentItem') || $item->pic_id === $user->id;
    }

    public function create(User $user): bool
    {
        return $user->can('Create:ContentItem');
    }

    public function update(User $user, ContentItem $item): bool
    {
        return $user->can('Update:ContentItem') || $item->pic_id === $user->id;
    }

    public function delete(User $user, ContentItem $item): bool
    {
        return $user->can('Delete:ContentItem');
    }

    public function deleteAny(User $user): bool
    {
        return $user->can('Delete:ContentItem');
    }

    /** Publishing itself only happens through approve(); the model refuses it without one. */
    public function move(User $user, ContentItem $item, ContentStage $to): bool
    {
        // Passing QC is the reviewer's call (SOP 7-2); the model refuses Approval from any other stage.
        if ($to === ContentStage::Approval && $item->stage === ContentStage::Qc) {
            return $this->qc($user, $item);
        }

        if ($user->can('Update:ContentItem')) {
            return true;
        }

        return $item->pic_id === $user->id && $item->stage->isProduction() && $to->isProduction() && $to !== ContentStage::Approval;
    }

    /** Cek sebelum publikasi (SOP 6-1: the PIC makes sure; 6-3: the Social Media Specialist or whoever is appointed). */
    public function checkPublish(User $user, ContentItem $item): bool
    {
        return $item->stage === ContentStage::Publishing && ($user->can('Update:ContentItem') || $item->pic_id === $user->id);
    }

    /** Lolos QC and Minta Perbaikan. */
    public function qc(User $user, ContentItem $item): bool
    {
        return $item->stage === ContentStage::Qc && $user->can('QC:ContentItem');
    }

    /** Setujui and Minta Revisi. */
    public function approve(User $user, ContentItem $item): bool
    {
        return $item->stage === ContentStage::Approval && $user->can($item->content_type->permission());
    }
}
