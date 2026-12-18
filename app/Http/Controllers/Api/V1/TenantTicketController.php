<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreTicketRequest;
use App\Http\Resources\V1\TicketResource;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Services\PortalActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TenantTicketController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tickets = Ticket::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => TicketResource::collection($tickets),
        ]);
    }

    public function show(Ticket $ticket): JsonResponse
    {
        Gate::authorize('view', $ticket);

        $messages = DB::table('ticket_messages')
            ->join('users', 'users.id', '=', 'ticket_messages.sender_id')
            ->where('ticket_id', $ticket->id)
            ->orderBy('ticket_messages.id')
            ->select('ticket_messages.id', 'ticket_messages.sender_id', 'ticket_messages.body', 'ticket_messages.read_at', 'ticket_messages.created_at', 'users.name as sender_name', 'users.role as sender_role')
            ->get();

        return response()->json([
            'data' => [
                'ticket' => new TicketResource($ticket),
                'messages' => $messages,
            ],
        ]);
    }

    public function store(StoreTicketRequest $request): JsonResponse
    {
        $data = $request->validated();

        $ticket = DB::transaction(function () use ($request, $data): Ticket {
            $created = Ticket::create([
                'user_id' => $request->user()->id,
                'subject' => $data['subject'],
                'category' => $data['category'],
                'priority' => $data['priority'],
                'status' => 'open',
                'last_message_at' => now(),
            ]);

            $attachments = $this->storeAttachments($request, $created->id);

            TicketMessage::create([
                'ticket_id' => $created->id,
                'sender_id' => $request->user()->id,
                'body' => $data['body'],
                'attachments' => $attachments,
            ]);

            PortalActivity::audit($request->user()->id, 'ticket.created', 'ticket', $created->id, ['subject', 'category', 'priority']);

            return $created;
        });

        return response()->json([
            'message' => 'Tiket keluhan berhasil dibuat.',
            'data' => new TicketResource($ticket),
        ], 201);
    }

    public function reply(Request $request, Ticket $ticket): JsonResponse
    {
        Gate::authorize('update', $ticket);

        $data = $request->validate([
            'body' => ['required_without:attachments', 'nullable', 'string', 'max:5000'],
            'attachments' => ['nullable', 'array', 'max:3'],
            'attachments.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $message = DB::transaction(function () use ($request, $ticket, $data): TicketMessage {
            $attachments = $this->storeAttachments($request, $ticket->id);

            $msg = TicketMessage::create([
                'ticket_id' => $ticket->id,
                'sender_id' => $request->user()->id,
                'body' => trim((string) ($data['body'] ?? '')),
                'attachments' => $attachments,
            ]);

            $ticket->forceFill([
                'last_message_at' => now(),
                'status' => $ticket->status === 'closed' ? 'open' : $ticket->status,
            ])->save();

            PortalActivity::audit($request->user()->id, 'ticket.replied', 'ticket', $ticket->id, ['body']);

            return $msg;
        });

        return response()->json([
            'message' => 'Balasan tiket terkirim.',
            'data' => [
                'id' => (int) $message->id,
                'ticket_id' => (int) $message->ticket_id,
                'sender_id' => (int) $message->sender_id,
                'body' => $message->body,
                'created_at' => $message->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    /**
     * @return list<string>
     */
    private function storeAttachments(Request $request, int $ticketId): array
    {
        $paths = [];
        foreach ($request->file('attachments', []) as $file) {
            $ext = strtolower($file->extension() ?: 'jpg');
            $path = 'tickets/'.$ticketId.'/'.Str::uuid().'.'.$ext;
            Storage::disk('local')->put($path, file_get_contents($file->getRealPath()));
            $paths[] = $path;
        }

        return $paths;
    }
}
