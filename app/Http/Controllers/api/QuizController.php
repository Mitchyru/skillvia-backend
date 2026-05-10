<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Quiz, QuizAttempt, Exchange};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class QuizController extends Controller
{
    public function generate(Request $request)
    {
        $request->validate([
            'topic'         => 'required|string|max:200',
            'difficulty'    => 'in:easy,medium,hard',
            'num_questions' => 'integer|min:3|max:10',
        ]);

        $topic     = $request->topic;
        $diff      = $request->difficulty ?? 'medium';
        $num       = $request->num_questions ?? 5;
        $diffLabel = match($diff) {
            'easy'  => 'mudah untuk pemula',
            'hard'  => 'sulit untuk tingkat lanjut',
            default => 'sedang untuk tingkat menengah',
        };

        $prompt = "Buat {$num} soal pilihan ganda tentang '{$topic}' tingkat {$diffLabel}.
Balas HANYA dengan JSON array valid, tanpa teks lain, tanpa markdown, tanpa backtick.
Format: [{\"question\":\"...\",\"options\":[\"A. ...\",\"B. ...\",\"C. ...\",\"D. ...\"],\"answer\":\"A\",\"explanation\":\"...\"}]";

        $apiKey = config('services.groq.key');
        if (!$apiKey) return response()->json(['message' => 'GROQ_API_KEY belum diset di .env'], 500);

        try {
            $res = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type'  => 'application/json',
            ])->timeout(30)->post('https://api.groq.com/openai/v1/chat/completions', [
                'model'       => 'llama-3.1-8b-instant',
                'max_tokens'  => 2000,
                'temperature' => 0.7,
                'messages'    => [
                    ['role' => 'system', 'content' => 'Kamu pembuat soal kuis edukasi. Balas hanya JSON array valid.'],
                    ['role' => 'user',   'content' => $prompt],
                ],
            ]);

            if (!$res->successful())
                return response()->json(['message' => 'Groq error: ' . ($res->json('error.message') ?? 'unknown')], 500);

            $text      = trim($res->json('choices.0.message.content') ?? '');
            $text      = preg_replace(['/^```(?:json)?\s*/i', '/\s*```$/i'], '', $text);
            $questions = json_decode(trim($text), true);

            if (!is_array($questions)) {
                preg_match('/\[.*\]/s', $text, $m);
                $questions = !empty($m[0]) ? json_decode($m[0], true) : null;
            }

            if (!is_array($questions) || empty($questions))
                return response()->json(['message' => 'AI gagal generate soal. Coba lagi.'], 500);

            return response()->json(['questions' => array_map(fn($q) => [
                'question'    => $q['question']    ?? '',
                'options'     => $q['options']     ?? ['A. -', 'B. -', 'C. -', 'D. -'],
                'answer'      => strtoupper($q['answer'] ?? 'A'),
                'explanation' => $q['explanation'] ?? '',
            ], array_slice($questions, 0, 10))]);

        } catch (\Exception $e) {
            return response()->json(['message' => 'Error: ' . $e->getMessage()], 500);
        }
    }

    public function store(Request $request)
    {
        $request->validate([
            'exchange_id'        => 'required|exists:exchanges,id',
            'title'              => 'required|string|max:255',
            'questions'          => 'required|array|min:1',
            'is_published'       => 'boolean',
            'pass_score'         => 'integer|min:1|max:100',
            'tutor_must_approve' => 'boolean',
        ]);

        $quiz = Quiz::create([
            'exchange_id'        => $request->exchange_id,
            'creator_id'         => $request->user()->id,
            'title'              => $request->title,
            'questions'          => $request->questions,
            'is_published'       => $request->is_published ?? true,
            'pass_score'         => $request->pass_score ?? 70,
            'tutor_must_approve' => $request->tutor_must_approve ?? true,
        ]);

        $exchange = Exchange::with(['requester', 'provider'])->find($request->exchange_id);
        $partner  = $exchange->requester_id === $request->user()->id ? $exchange->provider : $exchange->requester;
        $partner->sendNotification('quiz_created', '📝 Quiz Baru Tersedia!',
            $request->user()->name . ' membuat quiz: ' . $request->title,
            ['quiz_id' => $quiz->id, 'exchange_id' => $request->exchange_id]);

        return response()->json($quiz->load('creator:id,name'), 201);
    }

    /** Edit quiz — only creator, only before anyone attempts */
    public function update(Request $request, $id)
    {
        $quiz = Quiz::where('creator_id', $request->user()->id)->findOrFail($id);

        if ($quiz->attempts()->exists())
            return response()->json(['message' => 'Tidak bisa diedit setelah ada yang mengerjakan.'], 422);

        $request->validate([
            'title'              => 'sometimes|string|max:255',
            'questions'          => 'sometimes|array|min:1',
            'pass_score'         => 'sometimes|integer|min:1|max:100',
            'tutor_must_approve' => 'sometimes|boolean',
            'is_published'       => 'sometimes|boolean',
        ]);

        $quiz->update($request->only(['title', 'questions', 'pass_score', 'tutor_must_approve', 'is_published']));
        return response()->json($quiz->fresh());
    }

    public function show($id)
    {
        $quiz  = Quiz::with(['creator:id,name,avatar'])->findOrFail($id);
        $safeQ = collect($quiz->questions)->map(fn($q) => [
            'question' => $q['question'],
            'options'  => $q['options'],
        ])->toArray();
        return response()->json([...$quiz->toArray(), 'questions' => $safeQ, 'pass_score' => $quiz->pass_score ?? 70]);
    }

    public function showWithAnswers(Request $request, $id)
    {
        $quiz = Quiz::findOrFail($id);
        if ($quiz->creator_id !== $request->user()->id)
            return response()->json(['message' => 'Hanya creator yang bisa lihat kunci jawaban.'], 403);
        return response()->json($quiz);
    }

    public function attempt(Request $request, $id)
    {
        $request->validate(['answers' => 'required|array']);
        $quiz = Quiz::findOrFail($id);

        if ($quiz->creator_id === $request->user()->id)
            return response()->json(['message' => 'Tidak bisa mengerjakan quiz buatan sendiri.'], 422);

        if (QuizAttempt::where('quiz_id', $id)->where('user_id', $request->user()->id)->exists())
            return response()->json(['message' => 'Kamu sudah mengerjakan quiz ini.'], 422);

        $passScore = $quiz->pass_score ?? 70;
        $questions = $quiz->questions;
        $score     = 0;
        $results   = [];

        foreach ($questions as $i => $q) {
            $userAns = strtoupper($request->answers[$i] ?? '');
            $correct = strtoupper($q['answer']);
            $isRight = $userAns === $correct;
            if ($isRight) $score++;
            $results[] = [
                'question'    => $q['question'],
                'your_answer' => $userAns,
                'correct'     => $correct,
                'is_correct'  => $isRight,
                'explanation' => $q['explanation'] ?? '',
            ];
        }

        $pct           = count($questions) > 0 ? round(($score / count($questions)) * 100) : 0;
        $passed        = $pct >= $passScore;
        $xp            = $passed ? ($pct >= 90 ? 50 : 30) : 10;
        $tutorApproved = !($quiz->tutor_must_approve ?? true);

        $attempt = QuizAttempt::create([
            'quiz_id'        => $id,
            'user_id'        => $request->user()->id,
            'score'          => $pct,
            'answers'        => $results,
            'xp_earned'      => $xp,
            'passed'         => $passed,
            'tutor_approved' => $tutorApproved,
        ]);

        $request->user()->addXP($xp, 'quiz_attempt');

        if ($passed && ($quiz->tutor_must_approve ?? true)) {
            $creator = \App\Models\User::find($quiz->creator_id);
            $creator?->sendNotification('quiz_needs_approval', '✅ Quiz Lulus!',
                $request->user()->name . ' lulus quiz "' . $quiz->title . '" dengan nilai ' . $pct . '%.',
                ['quiz_id' => $id, 'attempt_id' => $attempt->id, 'exchange_id' => $quiz->exchange_id]);
        }

        if ($tutorApproved && $passed) {
            $this->checkAndCompleteExchange($quiz->exchange_id);
        }

        return response()->json([
            'score'          => $pct,
            'passed'         => $passed,
            'pass_score'     => $passScore,
            'xp'             => $xp,
            'results'        => $results,
            'tutor_approved' => $tutorApproved,
            'needs_approval' => $passed && ($quiz->tutor_must_approve ?? true),
        ]);
    }

    public function tutorApprove(Request $request, $attemptId)
    {
        $attempt  = QuizAttempt::with(['quiz', 'user'])->findOrFail($attemptId);
        $quiz     = $attempt->quiz;

        if ($request->user()->id !== $quiz->creator_id)
            return response()->json(['message' => 'Hanya pembuat quiz yang bisa menyetujui.'], 403);

        if (!$attempt->passed)
            return response()->json(['message' => 'Pelajar belum lulus (min. ' . ($quiz->pass_score ?? 70) . '%).'], 422);

        $attempt->update(['tutor_approved' => true, 'approved_at' => now()]);
        $request->user()->addXP(10, 'quiz_approved');

        $this->checkAndCompleteExchange($quiz->exchange_id);

        return response()->json(['message' => 'Attempt disetujui. Memeriksa status pertukaran...']);
    }

    /**
     * FIX: Both sides must complete before exchange finishes.
     * After completing, call CertificateController::issueAuto() to generate PDFs.
     */
    private function checkAndCompleteExchange(int $exchangeId): void
    {
        $exchange = Exchange::with(['requester', 'provider'])->find($exchangeId);
        if (!$exchange || $exchange->status !== 'accepted') return;

        $quizzes = Quiz::where('exchange_id', $exchangeId)->where('is_published', true)->get();
        if ($quizzes->isEmpty()) return;

        $needsApproval = $quizzes->where('tutor_must_approve', true);
        if ($needsApproval->isEmpty()) return;

        $allDone = $needsApproval->every(function ($quiz) use ($exchange) {
            $otherParty = $quiz->creator_id === $exchange->requester_id
                ? $exchange->provider_id
                : $exchange->requester_id;

            return QuizAttempt::where('quiz_id', $quiz->id)
                ->where('user_id', $otherParty)
                ->where('passed', true)
                ->where('tutor_approved', true)
                ->exists();
        });

        if ($allDone) {
            $this->finalizeExchange($exchange);
        }
    }

    private function finalizeExchange(Exchange $exchange): void
    {
        $exchange->update(['status' => 'completed']);
        $exchange->loadMissing(['requester', 'provider', 'offerSkill', 'wantSkill']);

        $exchange->requester->addXP(50, 'exchange_completed');
        $exchange->provider->addXP(50, 'exchange_completed');

        // FIX: Call issueAuto to generate PDF certificates for both parties
        \App\Http\Controllers\Api\CertificateController::issueAuto($exchange);

        foreach ([$exchange->requester, $exchange->provider] as $u) {
            $u->sendNotification('exchange_completed', '🎓 Pertukaran Selesai!',
                'Kedua pihak selesai belajar. Sertifikat PDF diterbitkan! +50 XP',
                ['exchange_id' => $exchange->id]);
        }
    }

    public function forExchange($exchangeId)
    {
        return response()->json(
            Quiz::where('exchange_id', $exchangeId)->where('is_published', true)
                ->with('creator:id,name,avatar')->get()
        );
    }

    public function exchangeAttempts(Request $request, $exchangeId)
    {
        $quizIds = Quiz::where('exchange_id', $exchangeId)->pluck('id');
        return response()->json(
            QuizAttempt::whereIn('quiz_id', $quizIds)
                ->with(['user:id,name,avatar', 'quiz:id,title,pass_score,creator_id,tutor_must_approve'])
                ->get()
        );
    }
}
