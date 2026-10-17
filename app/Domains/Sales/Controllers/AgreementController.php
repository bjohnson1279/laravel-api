<?php

namespace App\Domains\Sales\Controllers;

use App\Http\Controllers\Controller;

use App\Models\ServiceAgreement;
use App\Models\ServiceContract;
use App\Models\Job;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Dompdf\Dompdf;
use Dompdf\Options;

class AgreementController extends Controller
{
    public function generate(Request $request)
    {
        $data = $request->validate([
            'tenant_id' => 'required|uuid',
            'customer_id' => 'required|uuid',
            'property_id' => 'required|uuid',
            'cadence' => 'required|string',
            'start_date' => 'required|date',
            'recurring_amount' => 'required|numeric',
        ]);

        $data['status'] = 'draft';
        $agreement = ServiceAgreement::create($data);
        return response()->json($agreement);
    }

    public function sign(Request $request, $id)
    {
        $agreement = ServiceAgreement::findOrFail($id);
        $signatureData = $request->input('signature_data');

        $agreement->update([
            'signature_data' => $signatureData,
            'status' => 'signed',
            'signed_at' => now(),
        ]);

        // Generate PDF
        $options = new Options();
        $options->set('defaultFont', 'Helvetica');
        $dompdf = new Dompdf($options);
        $html = '<h1>Service Agreement</h1><p>ID: ' . $agreement->id . '</p><p>Signed by: ' . ($signatureData['name'] ?? 'Unknown') . '</p>';
        $dompdf->loadHtml($html);
        $dompdf->render();
        $pdfContent = $dompdf->output();

        if (!Storage::exists('pdfs')) {
            Storage::makeDirectory('pdfs');
        }
        $pdfPath = 'pdfs/' . $agreement->id . '.pdf';
        Storage::put($pdfPath, $pdfContent);

        $agreement->update(['pdf_path' => $pdfPath]);

        // Create Contract
        $contract = ServiceContract::create([
            'tenant_id' => $agreement->tenant_id,
            'customer_id' => $agreement->customer_id,
            'property_id' => $agreement->property_id,
            'cadence' => $agreement->cadence,
            'start_date' => $agreement->start_date,
            'recurring_amount' => $agreement->recurring_amount,
            'status' => 'active',
            'auto_renew' => true,
        ]);

        // Create Job
        Job::create([
            'tenant_id' => $agreement->tenant_id,
            'customer_id' => $agreement->customer_id,
            'property_id' => $agreement->property_id,
            'contract_id' => $contract->id,
            'status' => 'draft',
        ]);

        return response()->json(['message' => 'Agreement signed and processed', 'agreement_id' => $agreement->id]);
    }

    public function download($id)
    {
        $agreement = ServiceAgreement::findOrFail($id);
        if (!$agreement->pdf_path || !Storage::exists($agreement->pdf_path)) {
            return response()->json(['error' => 'PDF not found'], 404);
        }

        return Storage::download($agreement->pdf_path, 'agreement_' . $agreement->id . '.pdf');
    }
}
