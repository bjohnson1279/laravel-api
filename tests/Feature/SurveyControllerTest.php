<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Support\Facades\DB;
use Mockery;

class SurveyControllerTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Test GET /api/v1/surveys returns a list of surveys.
     */
    public function test_get_surveys_returns_survey_list(): void
    {
        $mockSurveys = [
            (object)[
                'id' => '11111111-1111-1111-1111-111111111111',
                'customer_id' => '22222222-2222-2222-2222-222222222222',
                'status' => 'sent',
                'sent_at' => '2026-10-01 10:00:00',
                'nps_score' => 9,
                'comments' => 'Excellent pest control service!',
                'responded_at' => '2026-10-02 14:00:00',
                'customer_name' => 'Alice Johnson',
            ],
            (object)[
                'id' => '33333333-3333-3333-3333-333333333333',
                'customer_id' => '44444444-4444-4444-4444-444444444444',
                'status' => 'sent',
                'sent_at' => '2026-09-30 08:30:00',
                'nps_score' => null,
                'comments' => null,
                'responded_at' => null,
                'customer_name' => 'Bob Smith',
            ],
        ];

        DB::shouldReceive('select')
            ->once()
            ->with(Mockery::on(fn($query) => str_contains($query, 'FROM surveys')))
            ->andReturn($mockSurveys);

        $response = $this->withoutMiddleware()->getJson('/api/v1/surveys');

        $response->assertStatus(200)
            ->assertJsonCount(2)
            ->assertJson([
                [
                    'id' => '11111111-1111-1111-1111-111111111111',
                    'customer_id' => '22222222-2222-2222-2222-222222222222',
                    'status' => 'sent',
                    'nps_score' => 9,
                    'customer_name' => 'Alice Johnson',
                ],
                [
                    'id' => '33333333-3333-3333-3333-333333333333',
                    'customer_id' => '44444444-4444-4444-4444-444444444444',
                    'status' => 'sent',
                    'nps_score' => null,
                    'customer_name' => 'Bob Smith',
                ],
            ]);
    }

    /**
     * Test GET /api/v1/surveys/{id} returns a single survey.
     */
    public function test_get_survey_by_id_returns_survey(): void
    {
        $surveyId = 'survey-uuid-1111';
        $mockSurvey = (object)[
            'id' => $surveyId,
            'customer_id' => 'cust-2222',
            'status' => 'sent',
            'nps_score' => 10,
            'comments' => 'Great work!',
        ];

        DB::shouldReceive('selectOne')
            ->once()
            ->with(Mockery::on(fn($query) => str_contains($query, 'FROM surveys')), [$surveyId])
            ->andReturn($mockSurvey);

        $response = $this->withoutMiddleware()->getJson("/api/v1/surveys/{$surveyId}");

        $response->assertStatus(200)
            ->assertJson([
                'id' => $surveyId,
                'status' => 'sent',
                'nps_score' => 10,
            ]);
    }

    /**
     * Test GET /api/v1/surveys/{id} returns 404 when not found.
     */
    public function test_get_survey_by_id_returns_404_when_not_found(): void
    {
        $surveyId = 'missing-uuid';

        DB::shouldReceive('selectOne')
            ->once()
            ->with(Mockery::on(fn($query) => str_contains($query, 'FROM surveys')), [$surveyId])
            ->andReturn(null);

        $response = $this->withoutMiddleware()->getJson("/api/v1/surveys/{$surveyId}");

        $response->assertStatus(404)
            ->assertJson(['error' => 'Not found']);
    }

    /**
     * Test POST /api/v1/surveys creates a new survey.
     */
    public function test_post_surveys_creates_survey(): void
    {
        $payload = [
            'tenantId' => 'tenant-1234',
            'customerId' => 'cust-5678',
            'jobId' => 'job-9012',
            'technicianId' => 'tech-3456',
        ];

        DB::shouldReceive('statement')
            ->once()
            ->with(
                Mockery::on(fn($query) => str_contains($query, 'INSERT INTO surveys')),
                Mockery::on(function ($bindings) use ($payload) {
                    return $bindings[0] === $payload['tenantId']
                        && $bindings[1] === $payload['customerId']
                        && $bindings[2] === $payload['jobId']
                        && $bindings[3] === $payload['technicianId'];
                })
            )
            ->andReturn(true);

        $response = $this->withoutMiddleware()->postJson('/api/v1/surveys', $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => 'created']);
    }

    /**
     * Test POST /api/v1/surveys/{id}/respond submits survey response.
     */
    public function test_respond_to_survey_success(): void
    {
        $surveyId = 'survey-uuid-1111';
        $payload = [
            'npsScore' => 9,
            'comments' => 'Very satisfied',
        ];

        DB::shouldReceive('statement')
            ->once()
            ->with(
                Mockery::on(fn($query) => str_contains($query, 'INSERT INTO survey_responses')),
                [$surveyId, 9, 'Very satisfied']
            )
            ->andReturn(true);

        DB::shouldReceive('statement')
            ->once()
            ->with(
                Mockery::on(fn($query) => str_contains($query, 'UPDATE surveys SET status')),
                [$surveyId]
            )
            ->andReturn(true);

        $response = $this->withoutMiddleware()->postJson("/api/v1/surveys/{$surveyId}/respond", $payload);

        $response->assertStatus(201)
            ->assertJson(['status' => 'submitted']);
    }

    /**
     * Test POST /api/v1/surveys/{id}/respond fails when score is invalid.
     */
    public function test_respond_to_survey_invalid_score(): void
    {
        $surveyId = 'survey-uuid-1111';
        $payload = [
            'npsScore' => 15, // Out of range 0-10
            'comments' => 'Too high',
        ];

        $response = $this->withoutMiddleware()->postJson("/api/v1/surveys/{$surveyId}/respond", $payload);

        $response->assertStatus(400)
            ->assertJson(['error' => 'NPS score must be between 0 and 10']);
    }

    /**
     * Test GET /api/v1/surveys/nps-dashboard calculates metrics correctly.
     */
    public function test_get_nps_dashboard_calculates_metrics(): void
    {
        $mockScores = [
            (object)['nps_score' => 10], // promoter
            (object)['nps_score' => 9],  // promoter
            (object)['nps_score' => 8],  // passive
            (object)['nps_score' => 7],  // passive
            (object)['nps_score' => 5],  // detractor
        ];

        DB::shouldReceive('select')
            ->once()
            ->with(Mockery::on(fn($query) => str_contains($query, 'SELECT nps_score FROM survey_responses')))
            ->andReturn($mockScores);

        $response = $this->withoutMiddleware()->getJson('/api/v1/surveys/nps-dashboard');

        // Total = 5, Promoters = 2, Passives = 2, Detractors = 1
        // NPS = round(((2 - 1) / 5) * 100) = 20
        // Avg = round((10 + 9 + 8 + 7 + 5) / 5, 1) = round(39 / 5, 1) = 7.8
        $response->assertStatus(200)
            ->assertJson([
                'nps' => 20,
                'avg' => 7.8,
                'total' => 5,
                'promoters' => 2,
                'passives' => 2,
                'detractors' => 1,
            ]);
    }

    /**
     * Test GET /api/v1/surveys/nps-dashboard returns zeros when no responses exist.
     */
    public function test_get_nps_dashboard_with_no_responses(): void
    {
        DB::shouldReceive('select')
            ->once()
            ->with(Mockery::on(fn($query) => str_contains($query, 'SELECT nps_score FROM survey_responses')))
            ->andReturn([]);

        $response = $this->withoutMiddleware()->getJson('/api/v1/surveys/nps-dashboard');

        $response->assertStatus(200)
            ->assertJson([
                'nps' => 0,
                'avg' => 0,
                'total' => 0,
                'promoters' => 0,
                'passives' => 0,
                'detractors' => 0,
            ]);
    }
}
