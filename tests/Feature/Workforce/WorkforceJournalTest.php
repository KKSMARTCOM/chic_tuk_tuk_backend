<?php

namespace Tests\Feature\Workforce;

use App\Domains\Audit\Domain\Enums\ActivityEvent;
use App\Domains\Workforce\Application\Journal\WorkforceJournal;
use App\Domains\Workforce\Domain\Models\LeaveRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Les traces de Workforce, sorties du journal commun, écrivent les mêmes phrases (2026-12). */
class WorkforceJournalTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_journal_de_workforce_ecrit_les_memes_phrases(): void
    {
        $journal = app(WorkforceJournal::class);
        $leave = LeaveRequest::factory()->create(['start_date' => '2026-10-05', 'requested_days' => 3]);
        $leave->driver->user->update(['name' => 'Koffi Mensah']);

        $journal->leaveDeleted($leave->id, $journal->leaveLabel($leave->refresh()));

        $line = Activity::query()->where('event', ActivityEvent::LeaveDeleted->value)->sole();
        $this->assertSame('a supprimé la pause de Koffi Mensah (3 jours à partir du 05/10/2026)', $line->description);
        $this->assertSame($leave->id, $line->properties['leave_id']);
    }

    public function test_le_demarrage_planifie_des_pauses_s_ecrit_au_nom_du_systeme(): void
    {
        app(WorkforceJournal::class)->leavesStarted(3);

        $line = Activity::query()->where('event', ActivityEvent::LeavesStarted->value)->sole();
        $this->assertSame("a démarré 3 pauses d'agents arrivées à leur date", $line->description);
        $this->assertSame('Système', $line->properties['actor']);
        $this->assertSame(3, $line->properties['count']);
    }
}
