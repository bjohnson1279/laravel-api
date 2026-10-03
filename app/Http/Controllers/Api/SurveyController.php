<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SurveyController extends Controller
{
    public function index()
    {
        $surveys = DB::select('
            SELECT s.id, s.customer_id, s.status, s.sent_at,
                   sr.nps_score, sr.comments, sr.responded_at,
                   c.name as customer_name
            FROM surveys s
            LEFT JOIN survey_responses sr ON sr.survey_id = s.id
            LEFT JOIN customers c ON c.id = s.customer_id
            ORDER BY s.sent_at DESC LIMIT 100
        ');
        return response()->json($surveys);
    }

    public function show($id)
    {
        $survey = DB::selectOne('SELECT s.*, sr.nps_score, sr.comments FROM surveys s LEFT JOIN survey_responses sr ON sr.survey_id = s.id WHERE s.id = ?', [$id]);
        if (!$survey) return response()->json(['error' => 'Not found'], 404);
        return response()->json($survey);
    }

    public function store(Request $request)
    {
        DB::statement('
            INSERT INTO surveys (id, tenant_id, customer_id, job_id, technician_id, status, expires_at)
            VALUES (gen_random_uuid(), ?, ?, ?, ?, \'sent\', NOW() + INTERVAL \'7 days\')
        ', [$request->tenantId, $request->customerId, $request->jobId, $request->technicianId]);
        return response()->json(['status' => 'created'], 201);
    }

    public function respond($id, Request $request)
    {
        $nps = $request->npsScore;
        if ($nps === null || $nps < 0 || $nps > 10) {
            return response()->json(['error' => 'NPS score must be between 0 and 10'], 400);
        }
        DB::statement('INSERT INTO survey_responses (id, survey_id, nps_score, comments) VALUES (gen_random_uuid(), ?, ?, ?)', [$id, $nps, $request->comments]);
        DB::statement('UPDATE surveys SET status = \'completed\' WHERE id = ?', [$id]);
        return response()->json(['status' => 'submitted'], 201);
    }

    public function npsDashboard()
    {
        $scores = DB::select('SELECT nps_score FROM survey_responses WHERE nps_score IS NOT NULL');
        $values = array_map(fn($r) => $r->nps_score, $scores);
        $total = count($values);
        $promoters = count(array_filter($values, fn($s) => $s >= 9));
        $passives = count(array_filter($values, fn($s) => $s >= 7 && $s <= 8));
        $detractors = count(array_filter($values, fn($s) => $s <= 6));
        $nps = $total > 0 ? round((($promoters - $detractors) / $total) * 100) : 0;
        $avg = $total > 0 ? round(array_sum($values) / $total, 1) : 0;
        return response()->json(compact('nps', 'avg', 'total', 'promoters', 'passives', 'detractors'));
    }
}
