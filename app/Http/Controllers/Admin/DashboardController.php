<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class DashboardController extends Controller
{
    private const ACTIVE = ['pending', 'scheduled', 'upcoming', 'confirmed'];

    public function stats()
    {
        $today = today();
        $thisMonth = $today->copy()->startOfMonth();
        $lastMonth = $thisMonth->copy()->subMonth();

        // Last 30 days, including days with zero appointments.
        $from30 = $today->copy()->subDays(29);
        $counts = Appointment::where('status', '!=', 'cancelled')
            ->whereBetween('date', [$from30->toDateString(), $today->toDateString()])
            ->selectRaw('date, count(*) as c')
            ->groupBy('date')
            ->pluck('c', 'date');
        $byDay = [];
        for ($d = $from30->copy(); $d->lte($today); $d->addDay()) {
            $byDay[] = ['date' => $d->toDateString(), 'count' => (int) ($counts[$d->toDateString()] ?? 0)];
        }

        // Last 6 months of revenue (grouped in PHP so it works on SQLite and MySQL).
        $from6 = $thisMonth->copy()->subMonths(5);
        $revenueRows = $this->revenue()
            ->whereBetween('date', [$from6->toDateString(), $thisMonth->copy()->endOfMonth()->toDateString()])
            ->get(['date', 'price'])
            ->groupBy(fn ($a) => substr($a->date, 0, 7))
            ->map->sum('price');
        $byMonth = [];
        for ($m = $from6->copy(); $m->lte($thisMonth); $m->addMonth()) {
            $byMonth[] = ['month' => $m->format('Y-m'), 'revenue' => (int) ($revenueRows[$m->format('Y-m')] ?? 0)];
        }

        $recent = Appointment::where('created_at', '>=', now()->subDays(30));
        $recentTotal = (clone $recent)->count();

        return [
            'today_appointments' => Appointment::whereDate('date', $today)->where('status', '!=', 'cancelled')->count(),
            'upcoming_appointments' => Appointment::whereIn('status', self::ACTIVE)->where('date', '>=', $today->toDateString())->count(),
            'month_revenue' => $this->revenueBetween($thisMonth, $thisMonth->copy()->endOfMonth()),
            'previous_month_revenue' => $this->revenueBetween($lastMonth, $lastMonth->copy()->endOfMonth()),
            'new_patients_month' => $this->patientsBetween($thisMonth, now()),
            'previous_new_patients_month' => $this->patientsBetween($lastMonth, $thisMonth->copy()->subSecond()),
            'cancellation_rate' => $recentTotal ? round((clone $recent)->where('status', 'cancelled')->count() / $recentTotal, 4) : 0,
            'appointments_by_day' => $byDay,
            'revenue_by_month' => $byMonth,
            'services_breakdown' => Appointment::where('status', '!=', 'cancelled')
                ->selectRaw('service, count(*) as count')
                ->groupBy('service')
                ->orderByDesc('count')
                ->get()
                ->map(fn ($r) => ['service' => $r->service, 'count' => (int) $r->count]),
            'today' => Appointment::with('user')->whereDate('date', $today)->orderBy('time')->get(),
        ];
    }

    public function calendar(Request $request)
    {
        $data = $request->validate([
            'from' => 'required|date_format:Y-m-d',
            'to' => 'required|date_format:Y-m-d|after_or_equal:from',
            'doctor_id' => 'nullable|integer',
        ]);

        if (Carbon::parse($data['from'])->diffInDays(Carbon::parse($data['to'])) > 62) {
            abort(422, 'Please request at most two months at a time.');
        }

        return Appointment::with('user')
            ->whereBetween('date', [$data['from'], $data['to']])
            ->when($data['doctor_id'] ?? null, fn ($q, $id) => $q->where('doctor_id', $id))
            ->orderBy('date')
            ->orderBy('time')
            ->get();
    }

    /** Paid online, or completed pay-in-person visits. */
    private function revenue(): Builder
    {
        return Appointment::query()->where(fn ($q) => $q
            ->where('payment_status', 'paid')
            ->orWhere(fn ($q) => $q->where('status', 'completed')->where('payment_status', 'pay_in_person')));
    }

    private function revenueBetween(Carbon $from, Carbon $to): int
    {
        return (int) $this->revenue()->whereBetween('date', [$from->toDateString(), $to->toDateString()])->sum('price');
    }

    private function patientsBetween(Carbon $from, Carbon $to): int
    {
        return User::where('role', '!=', 'admin')->whereBetween('created_at', [$from, $to])->count();
    }
}
