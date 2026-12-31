<?php

namespace App\Domains\Booking\Application\Actions;

use App\Domains\Finance\Application\Actions\ListFinanceTodos;
use App\Domains\Fleet\Application\Actions\ListFleetTodos;
use App\Domains\Identity\Domain\Models\User;
use App\Domains\Workforce\Application\Actions\ListWorkforceTodos;
use App\Shared\Data\DashboardTodoData;

/**
 * Tous les dossiers « À traiter » que l'administrateur peut traiter, les plus urgents d'abord.
 */
final class BuildDashboardTodo
{
    public function __construct(
        private readonly ListBookingTodos $bookings,
        private readonly ListFleetTodos $fleet,
        private readonly ListFinanceTodos $finance,
        private readonly ListWorkforceTodos $workforce,
    ) {}

    /** @return list<DashboardTodoData> */
    public function __invoke(User $viewer): array
    {
        $todos = [...($this->bookings)($viewer), ...($this->fleet)($viewer), ...($this->finance)($viewer), ...($this->workforce)($viewer)];
        $rank = fn (DashboardTodoData $todo) => [array_search($todo->urgency, DashboardTodoData::URGENCIES, true), array_search($todo->type, DashboardTodoData::TYPES, true)];
        // Le tri est stable : à rang égal, chaque liste garde son ordre.
        usort($todos, fn (DashboardTodoData $a, DashboardTodoData $b) => $rank($a) <=> $rank($b));

        return $todos;
    }
}
