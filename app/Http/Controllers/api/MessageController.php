<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\{Exchange, Message};
use Illuminate\Http\Request;

class MessageController extends Controller
{
    /**
     * FIX: Use url() helper — always correct regardless of APP_URL config.
     * url('storage/path') builds from actual request host:port.
     */
    private function attachmentUrl(?string $path): ?string
    {
        if (!$path) return null;
        return url('storage/' . $path);
    }

    private function formatMsg(Message $msg): array
    {
        return [
            'id'                => $msg->id,
            'exchange_id'       => $msg->exchange_id,
            'sender_id'         => $msg->sender_id,
            'body'              => $msg->body,
            'created_at'        => $msg->created_at,
            'read_at'           => $msg->read_at,
            'sender'            => $msg->sender,
            'sender_avatar_url' => $msg->sender?->avatar_url,
            'attachment_path'   => $msg->attachment_path,
            'attachment_name'   => $msg->attachment_name,
            'attachment_type'   => $msg->attachment_type,
            'attachment_url'    => $this->attachmentUrl($msg->attachment_path),
        ];
    }

    public function index($exchangeId)
    {
        return response()->json(
            Message::where('exchange_id', $exchangeId)
                ->with('sender:id,name,avatar')
                ->orderBy('created_at')
                ->get()
                ->map(fn($m) => $this->formatMsg($m))
        );
    }

    public function store(Request $request)
    {
        // ── END DEBUG ──
        $request->validate([
            'exchange_id' => 'required|exists:exchanges,id',
            'body'        => 'nullable|string|max:2000',
            'attachment'  => 'nullable|file|max:10240|mimes:jpg,jpeg,png,gif,pdf,doc,docx,zip,txt',
        ]);

        if (!trim($request->body ?? '') && !$request->hasFile('attachment'))
            return response()->json(['message' => 'Pesan atau file wajib diisi.'], 422);

        $exchange = Exchange::where('id', $request->exchange_id)
            ->where(fn($q) => $q
                ->where('requester_id', $request->user()->id)
                ->orWhere('provider_id', $request->user()->id)
            )->firstOrFail();

        $attPath = $attName = $attType = null;
        if ($request->hasFile('attachment')) {
            $file    = $request->file('attachment');
            $attPath = $file->store('attachments', 'public');
            $attName = $file->getClientOriginalName();
            $attType = $file->getMimeType();
        }

        $msg = Message::create([
            'exchange_id'     => $exchange->id,
            'sender_id'       => $request->user()->id,
            'body'            => trim($request->body ?? ''),
            'attachment_path' => $attPath,
            'attachment_name' => $attName,
            'attachment_type' => $attType,
        ]);
        $msg->load('sender:id,name,avatar');
        return response()->json($this->formatMsg($msg), 201);
    }

    public function markRead(Request $request, $exchangeId)
    {
        Message::where('exchange_id', $exchangeId)
            ->where('sender_id', '!=', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
        return response()->json(['ok' => true]);
    }

    public function conversations(Request $request)
    {
        $uid = $request->user()->id;
        return response()->json(
            Exchange::where(fn($q) => $q->where('requester_id', $uid)->orWhere('provider_id', $uid))
                ->whereIn('status', ['accepted', 'completed'])
                ->with(['requester:id,name,avatar', 'provider:id,name,avatar', 'offerSkill:id,name', 'wantSkill:id,name'])
                ->get()
                ->map(function ($e) use ($uid) {
                    $last            = $e->messages()->latest()->first();
                    $e->last_message = $last ? [
                        'body'            => $last->body,
                        'attachment_name' => $last->attachment_name,
                        'created_at'      => $last->created_at,
                    ] : null;
                    $e->unread_count = Message::where('exchange_id', $e->id)
                        ->where('sender_id', '!=', $uid)->whereNull('read_at')->count();
                    $e->partner = $e->requester_id === $uid ? $e->provider : $e->requester;
                    return $e;
                })
                ->sortByDesc(fn($e) => $e->last_message['created_at'] ?? null)
                ->values()
        );
    }
}
