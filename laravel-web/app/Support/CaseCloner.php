<?php

namespace App\Support;

use App\Enums\CaseMode;
use App\Models\CaseEvent;
use App\Models\CaseParty;
use App\Models\CourtCase;
use App\Models\Document;
use App\Models\Office;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CaseCloner
{
    public static function cloneFor(CourtCase $source, User $requester): CourtCase
    {
        $joinedOfficeId = (int) ($requester->joined_office_id ?? 0);
        if ($joinedOfficeId <= 0) {
            throw ValidationException::withMessages([
                'case_unique_id' => Office::joinRequiredMessage(),
            ]);
        }

        if ($reason = Usage::caseBlockReason($requester)) {
            throw ValidationException::withMessages([
                'case_unique_id' => $reason,
            ]);
        }

        $parties = CaseParty::withoutGlobalScopes()
            ->where('case_id', $source->id)
            ->orderBy('side')
            ->orderBy('sort_order')
            ->get();
        $documents = Document::withoutGlobalScopes()
            ->where('case_id', $source->id)
            ->get();
        $events = CaseEvent::withoutGlobalScopes()
            ->where('case_id', $source->id)
            ->orderByDesc('event_date')
            ->orderByDesc('id')
            ->get();
        $ownerId = (int) ($requester->owner_id ?: $requester->id);

        return DB::transaction(function () use ($source, $joinedOfficeId, $ownerId, $parties, $documents, $events) {
            $clone = CourtCase::withoutEvents(function () use ($source, $joinedOfficeId, $ownerId) {
                return CourtCase::withoutGlobalScopes()->create([
                    'user_id' => $ownerId,
                    'office_id' => CourtCase::encodeOfficeIds($joinedOfficeId),
                    'title' => $source->title,
                    'parties_label' => $source->parties_label,
                    'state' => $source->state,
                    'district' => $source->district,
                    'area' => $source->area,
                    'court' => $source->court,
                    'client_phone' => $source->client_phone,
                    'case_number' => $source->case_number,
                    'case_year' => $source->case_year,
                    'case_unique_id' => Casebook::caseUniqueId($source->case_number, $source->case_year),
                    'allowed_users' => [],
                    'case_type_id' => $source->case_type_id,
                    'type' => $source->type,
                    'status' => $source->status,
                    'priority' => $source->priority,
                    'next_hearing' => $source->next_hearing,
                    'judge' => $source->judge,
                    'stage' => $source->stage,
                    'is_pinned' => false,
                    'star' => false,
                    'tasks' => $source->tasks,
                    'party1_role' => $source->party1_role,
                    'party2_role' => $source->party2_role,
                    'mode' => CaseMode::Office->value,
                    'counsel' => $source->counsel,
                    'court_type' => $source->court_type,
                ]);
            });

            Usage::change($ownerId, cases: 1);

            foreach ($parties as $party) {
                $clone->caseParties()->create([
                    'side' => $party->side,
                    'name' => $party->name,
                    'phone' => $party->phone,
                    'sort_order' => $party->sort_order,
                ]);
            }

            $disk = Casebook::files();

            foreach ($documents as $document) {
                $clone->documents()->create([
                    'name' => $document->name,
                    'folder' => $document->folder,
                    'size' => $document->size,
                    'bytes' => $document->bytes,
                    'file_path' => self::copyStoredFile($disk, $document->file_path, 'documents'),
                ]);
            }

            foreach ($events as $event) {
                $clone->events()->create([
                    'event_date' => $event->event_date,
                    'title' => $event->title,
                    'description' => $event->description,
                    'file_name' => $event->file_name,
                    'file_size' => $event->file_size,
                    'bytes' => $event->bytes,
                    'file_path' => self::copyStoredFile($disk, $event->file_path, 'event-files'),
                    'is_hearing' => $event->is_hearing,
                ]);
            }

            return $clone->fresh();
        });
    }

    private static function copyStoredFile(Filesystem $disk, ?string $path, string $folder): ?string
    {
        if (! filled($path) || ! $disk->exists($path)) {
            return null;
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $target = $folder.'/'.Str::uuid().($extension !== '' ? '.'.$extension : '');
        $disk->copy($path, $target);

        return $target;
    }
}
