<?php

namespace App\Services\Plan;

use App\Models\Itinerary;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

class PlanPdfService
{
    public function export(Itinerary $plan): string
    {
        $plan->load(['items.place', 'user']);

        $pdf = Pdf::loadView('pdf.plan', [
            'plan' => $plan,
        ])->setPaper('a4');

        $filename = 'plans/plan-' . $plan->id . '-' . now()->format('YmdHis') . '.pdf';
        Storage::disk('public')->put($filename, $pdf->output());

        $plan->update(['pdf_path' => $filename]);

        return $filename;
    }

    public function download(Itinerary $plan)
    {
        $path = $this->export($plan);

        return Storage::disk('public')->download($path, $this->downloadName($plan));
    }

    private function downloadName(Itinerary $plan): string
    {
        $safe = preg_replace('/[^A-Za-z0-9_\-]+/', '_', $plan->title) ?: 'plan';

        return $safe . '-' . $plan->id . '.pdf';
    }
}
