<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class SendMonthlyFinanceReportJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $month)
    {
    }

    public function handle(): void
    {
        $start = \Carbon\Carbon::createFromFormat('Y-m', $this->month)->startOfMonth();
        $end = (clone $start)->endOfMonth();

        $summary = DB::table('call_transactions')
            ->whereBetween('created_at', [$start->toDateTimeString(), $end->toDateTimeString()])
            ->selectRaw('
                COUNT(*) as total_calls,
                COALESCE(SUM(cost), 0) as total_cost,
                COALESCE(SUM(revenue), 0) as total_revenue,
                COALESCE(SUM(revenue - cost), 0) as net_profit
            ')
            ->first();

        $revenue = (float) ($summary->total_revenue ?? 0);
        $cost = (float) ($summary->total_cost ?? 0);
        $profit = (float) ($summary->net_profit ?? 0);
        $margin = $revenue > 0 ? round(($profit / $revenue) * 100, 2) : 0.0;

        $body = sprintf(
            "Call Force AI — Monthly Finance Summary (%s)\nCalls: %d\nRevenue: ₹%.2f\nCost: ₹%.2f\nNet Profit: ₹%.2f (%.2f%%)",
            $this->month,
            (int) ($summary->total_calls ?? 0),
            $revenue,
            $cost,
            $profit,
            $margin
        );

        $recipient = (string) config('callforce.finance_report_recipient');

        Mail::raw($body, function ($message) use ($recipient) {
            $message->to($recipient)
                ->subject("Call Force AI Finance Report - {$this->month}");
        });

        Log::info('Monthly finance report dispatched', ['month' => $this->month, 'recipient' => $recipient]);
    }
}
