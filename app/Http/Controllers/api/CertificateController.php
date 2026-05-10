<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\Exchange;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;

class CertificateController extends Controller
{
    public function my(Request $request)
    {
        return response()->json(
            $request->user()->certificates()
                ->with('skill')
                ->latest()
                ->get()
                ->map(fn($c) => [
                    ...$c->toArray(),
                    'pdf_url'    => $c->pdf_path ? url('storage/' . $c->pdf_path) : null,
                    'skill_name' => $c->skill_name ?? $c->skill?->name ?? 'Skill',
                ])
        );
    }

    public function show($id)
    {
        $cert = Certificate::with(['user', 'skill'])->findOrFail($id);
        return response()->json([
            ...$cert->toArray(),
            'pdf_url'    => $cert->pdf_path ? url('storage/' . $cert->pdf_path) : null,
            'skill_name' => $cert->skill_name ?? $cert->skill?->name ?? 'Skill',
        ]);
    }

    public function issue(Request $request)
    {
        $request->validate([
            'exchange_id'  => 'required|exists:exchanges,id',
            'recipient_id' => 'required|exists:users,id',
            'skill_name'   => 'required|string|max:255',
            'description'  => 'required|string|max:1000',
            'quiz_score'   => 'nullable|integer|min:0|max:100',
        ]);

        $exchange  = Exchange::with(['requester', 'provider', 'offerSkill', 'wantSkill'])->findOrFail($request->exchange_id);
        $recipient = \App\Models\User::findOrFail($request->recipient_id);
        $tutor     = $request->user();

        if (!in_array($tutor->id, [$exchange->requester_id, $exchange->provider_id]))
            return response()->json(['message' => 'Kamu bukan bagian dari exchange ini.'], 403);

        if ($recipient->id === $tutor->id)
            return response()->json(['message' => 'Tidak bisa menerbitkan sertifikat untuk diri sendiri.'], 422);

        $skillId = $tutor->id === $exchange->requester_id
            ? $exchange->want_skill_id
            : $exchange->offer_skill_id;

        $cert = static::buildCertificateStatic($recipient, $tutor, $skillId, [
            'skill_name'  => $request->skill_name,
            'description' => $request->description,
            'quiz_score'  => $request->quiz_score,
        ]);

        $recipient->sendNotification('certificate_issued', '🎓 Sertifikat Diterbitkan!',
            $tutor->name . ' menerbitkan sertifikat ' . $request->skill_name . ' untukmu.',
            ['certificate_id' => $cert->id]);

        return response()->json([
            'certificate' => [
                ...$cert->toArray(),
                'pdf_url' => $cert->pdf_path ? url('storage/' . $cert->pdf_path) : null,
            ],
            'message' => 'Sertifikat berhasil diterbitkan!',
        ], 201);
    }

    /**
     * Auto-issue sertifikat ke dua pihak saat exchange selesai.
     * FIX: Ambil nama skill dengan benar dari relasi exchange.
     */
    public static function issueAuto(Exchange $exchange): void
    {
        $exchange->loadMissing(['requester', 'provider', 'offerSkill', 'wantSkill']);

        // Requester mempelajari want_skill dari provider
        static::buildCertificateStatic(
            $exchange->requester,                     // pelajar
            $exchange->provider,                      // instruktur
            $exchange->want_skill_id,
            [
                'skill_name'  => $exchange->wantSkill?->name ?? 'Skill',
                'description' => 'Telah menyelesaikan program pertukaran ilmu dan berhasil mempelajari '
                    . ($exchange->wantSkill?->name ?? 'skill')
                    . ' melalui platform SkillVia.',
                'quiz_score'  => null,
            ]
        );

        // Provider mempelajari offer_skill dari requester
        static::buildCertificateStatic(
            $exchange->provider,                      // pelajar
            $exchange->requester,                     // instruktur
            $exchange->offer_skill_id,
            [
                'skill_name'  => $exchange->offerSkill?->name ?? 'Skill',
                'description' => 'Telah menyelesaikan program pertukaran ilmu dan berhasil mempelajari '
                    . ($exchange->offerSkill?->name ?? 'skill')
                    . ' melalui platform SkillVia.',
                'quiz_score'  => null,
            ]
        );
    }

    private static function buildCertificateStatic($recipient, $tutor, $skillId, array $data): Certificate
    {
        $certNumber = 'SV-' . strtoupper(Str::random(4)) . '-' . date('Y') . '-' . str_pad($recipient->id, 4, '0', STR_PAD_LEFT);

        $pdfData = [
            'recipient_name' => $recipient->name,
            'tutor_name'     => $tutor->name,
            'skill_name'     => $data['skill_name'],   // nama skill yang dipelajari
            'description'    => $data['description'],
            'quiz_score'     => $data['quiz_score'] ?? null,
            'cert_number'    => $certNumber,
            'issued_date'    => now()->translatedFormat('d F Y'),
        ];

        $pdfPath = static::generatePDF($pdfData);

        return Certificate::updateOrCreate(
            ['user_id' => $recipient->id, 'skill_id' => $skillId],
            [
                'session_count'      => 1,
                'issued_at'          => now(),
                'recipient_name'     => $pdfData['recipient_name'],
                'tutor_name'         => $pdfData['tutor_name'],
                'skill_name'         => $pdfData['skill_name'],
                'description'        => $pdfData['description'],
                'quiz_score'         => $pdfData['quiz_score'],
                'pdf_path'           => $pdfPath,
                'certificate_number' => $certNumber,
            ]
        );
    }

    private static function generatePDF(array $d): string
    {
        Storage::disk('public')->makeDirectory('certificates');

        $html     = static::buildHTML($d);
        $filename = 'certificates/' . Str::uuid() . '.pdf';
        $fullPath = storage_path('app/public/' . $filename);

        if (class_exists(\Dompdf\Dompdf::class)) {
            $options = new \Dompdf\Options();
            $options->set('isHtml5ParserEnabled', true);
            $options->set('isRemoteEnabled', false);
            $options->set('defaultFont', 'DejaVu Sans');

            $dompdf = new \Dompdf\Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'landscape');
            $dompdf->render();
            file_put_contents($fullPath, $dompdf->output());
            return $filename;
        }

        // Fallback HTML
        $htmlFile = 'certificates/' . Str::uuid() . '.html';
        Storage::disk('public')->put($htmlFile, $html);
        return $htmlFile;
    }

    /**
     * HTML template mengikuti style yang diunggah user:
     * - Background putih dengan dekorasi sudut merah
     * - Header platform di atas
     * - Judul SERTIFIKAT besar
     * - Nama pelajar kursif besar
     * - Nama skill merah tebal
     * - Footer dengan badge, tanda tangan instruktur, logo SkillVia
     */
    private static function buildHTML(array $d): string
    {
        $score     = $d['quiz_score'] !== null
            ? "<span style='background:#fee2e2;color:#dc2626;padding:2px 10px;border-radius:20px;font-size:12px;font-weight:700;'>Nilai: {$d['quiz_score']}%</span>"
            : '';
        $recipient = htmlspecialchars($d['recipient_name']);
        $tutor     = htmlspecialchars($d['tutor_name']);
        $skill     = htmlspecialchars(strtoupper($d['skill_name']));
        $skillNorm = htmlspecialchars($d['skill_name']);
        $certNum   = htmlspecialchars($d['cert_number']);
        $date      = htmlspecialchars($d['issued_date']);

        return "<!DOCTYPE html>
<html>
<head>
<meta charset='UTF-8'>
<style>
  * { margin:0; padding:0; box-sizing:border-box; }
  body {
    font-family: Arial, sans-serif;
    width: 297mm;
    height: 210mm;
    background: #ffffff;
    overflow: hidden;
  }
  .page {
    width: 297mm;
    height: 210mm;
    position: relative;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: space-between;
    padding: 28px 50px 22px;
    background: #fff;
  }

  /* ── corner decorations ── */
  .corner { position: absolute; width: 90px; height: 90px; overflow: hidden; }
  .corner-tl { top: 0; left: 0; }
  .corner-tr { top: 0; right: 0; transform: scaleX(-1); }
  .corner-bl { bottom: 0; left: 0; transform: scaleY(-1); }
  .corner-br { bottom: 0; right: 0; transform: scale(-1); }
  .corner svg { width: 90px; height: 90px; }

  /* ── header ── */
  .header {
    text-align: center;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 4px;
    color: #1a1a1a;
    text-transform: uppercase;
    margin-top: 4px;
  }

  /* ── title ── */
  .title-block { text-align: center; margin: 0; }
  .title-top {
    font-size: 38px;
    font-weight: 900;
    color: #1a1a1a;
    letter-spacing: 6px;
    text-transform: uppercase;
    line-height: 1;
  }
  .title-bottom {
    font-size: 38px;
    font-weight: 900;
    color: #dc2626;
    letter-spacing: 6px;
    text-transform: uppercase;
    line-height: 1.1;
  }

  /* ── body ── */
  .body-block { text-align: center; }
  .given-to {
    font-size: 13px;
    color: #555;
    margin-bottom: 6px;
  }
  .recipient-name {
    font-size: 40px;
    font-style: italic;
    font-weight: 700;
    color: #1a1a1a;
    border-bottom: 2px solid #ccc;
    padding-bottom: 4px;
    display: inline-block;
    min-width: 320px;
    margin-bottom: 8px;
    line-height: 1.2;
  }
  .completed-text {
    font-size: 13px;
    color: #555;
    margin-bottom: 4px;
  }
  .skill-name {
    font-size: 22px;
    font-weight: 900;
    color: #dc2626;
    letter-spacing: 2px;
    text-transform: uppercase;
  }

  /* ── footer ── */
  .footer {
    width: 100%;
    display: flex;
    align-items: flex-end;
    justify-content: space-between;
    padding: 0 10px;
  }
  .footer-left {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 2px;
  }
  .medal { font-size: 44px; line-height: 1; }
  .cert-num { font-size: 8px; color: #aaa; font-family: monospace; }

  .footer-center {
    text-align: center;
    flex: 1;
    padding: 0 20px;
  }
  .sign-line {
    width: 180px;
    height: 1px;
    background: #999;
    margin: 0 auto 4px;
  }
  .sign-name  { font-size: 14px; font-weight: 700; color: #1a1a1a; }
  .sign-role  { font-size: 11px; color: #666; }
  .sign-date  { font-size: 11px; color: #666; margin-top: 2px; }

  .footer-right {
    text-align: right;
  }
  .logo {
    font-size: 20px;
    font-weight: 900;
    color: #1a1a1a;
  }
  .logo span { color: #dc2626; }
  .logo-sub {
    font-size: 9px;
    color: #999;
    letter-spacing: 2px;
    text-transform: uppercase;
  }
</style>
</head>
<body>
<div class='page'>

  <!-- Corner decorations (red triangles like the uploaded design) -->
  <div class='corner corner-tl'>
    <svg viewBox='0 0 90 90' xmlns='http://www.w3.org/2000/svg'>
      <polygon points='0,0 90,0 0,90' fill='#dc2626'/>
      <polygon points='0,0 60,0 0,60' fill='#ffffff'/>
      <polygon points='0,0 40,0 0,40' fill='#dc2626' opacity='0.7'/>
    </svg>
  </div>
  <div class='corner corner-tr'>
    <svg viewBox='0 0 90 90' xmlns='http://www.w3.org/2000/svg'>
      <polygon points='0,0 90,0 0,90' fill='#dc2626'/>
      <polygon points='0,0 60,0 0,60' fill='#ffffff'/>
      <polygon points='0,0 40,0 0,40' fill='#dc2626' opacity='0.7'/>
    </svg>
  </div>
  <div class='corner corner-bl'>
    <svg viewBox='0 0 90 90' xmlns='http://www.w3.org/2000/svg'>
      <polygon points='0,0 90,0 0,90' fill='#dc2626'/>
      <polygon points='0,0 60,0 0,60' fill='#ffffff'/>
      <polygon points='0,0 40,0 0,40' fill='#dc2626' opacity='0.7'/>
    </svg>
  </div>
  <div class='corner corner-br'>
    <svg viewBox='0 0 90 90' xmlns='http://www.w3.org/2000/svg'>
      <polygon points='0,0 90,0 0,90' fill='#dc2626'/>
      <polygon points='0,0 60,0 0,60' fill='#ffffff'/>
      <polygon points='0,0 40,0 0,40' fill='#dc2626' opacity='0.7'/>
    </svg>
  </div>

  <!-- Header -->
  <div class='header'>SkillVia Platform</div>

  <!-- Title -->
  <div class='title-block'>
    <div class='title-top'>Sertifikat</div>
    <div class='title-bottom'>Kelulusan</div>
  </div>

  <!-- Body -->
  <div class='body-block'>
    <p class='given-to'>Sertifikat ini diberikan kepada</p>
    <div class='recipient-name'>{$recipient}</div>
    <p class='completed-text'>Telah berhasil menyelesaikan pembelajaran</p>
    <div class='skill-name'>{$skill}</div>
    <div style='margin-top:6px'>{$score}</div>
  </div>

  <!-- Footer -->
  <div class='footer'>
    <div class='footer-left'>
      <div class='medal'>🏅</div>
      <div class='cert-num'>{$certNum}</div>
    </div>

    <div class='footer-center'>
      <div class='sign-line'></div>
      <div class='sign-name'>{$tutor}</div>
      <div class='sign-role'>Instruktur</div>
      <div class='sign-date'>{$date}</div>
    </div>

    <div class='footer-right'>
      <div class='logo'>Skill<span>Via</span></div>
      <div class='logo-sub'>Platform Barter Ilmu</div>
    </div>
  </div>

</div>
</body>
</html>";
    }
}
