<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\TicketResource;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Services\PortalActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OwnerTicketController extends Controller
{
    public function index(): JsonResponse
    {
        $tickets = Ticket::query()
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => TicketResource::collection($tickets),
        ]);
    }

    public function reply(Request $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $message = DB::transaction(function () use ($request, $ticket, $data): TicketMessage {
            $msg = TicketMessage::create([
                'ticket_id' => $ticket->id,
                'sender_id' => $request->user()->id,
                'body' => trim($data['body']),
                'attachments' => [],
            ]);

            $ticket->forceFill([
                'last_message_at' => now(),
                'status' => $ticket->status === 'open' ? 'in_progress' : $ticket->status,
            ])->save();

            PortalActivity::audit($request->user()->id, 'ticket.owner_replied', 'ticket', $ticket->id, ['body']);

            return $msg;
        });

        return response()->json([
            'message' => 'Balasan pemilik terkirim.',
            'data' => [
                'id' => (int) $message->id,
                'ticket_id' => (int) $message->ticket_id,
                'sender_id' => (int) $message->sender_id,
                'body' => $message->body,
                'created_at' => $message->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function updateStatus(Request $request, Ticket $ticket): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:open,in_progress,approved,rejected,resolved,closed'],
        ]);

        DB::transaction(function () use ($request, $ticket, $data): void {
            $ticket->forceFill([
                'status' => $data['status'],
                'closed_at' => in_array($data['status'], ['resolved', 'closed'], true) ? now() : null,
            ])->save();

            PortalActivity::audit($request->user()->id, 'ticket.status_updated', 'ticket', $ticket->id, ['status']);
            PortalActivity::notify(
                (int) $ticket->user_id,
                'ticket-status-'.$ticket->id.'-'.$data['status'].'-'.now()->timestamp,
                'Status tiket diperbarui',
                'Status tiket "'.$ticket->subject.'" kini menjadi '.$data['status'].'.',
                '/penyewa/tiket/'.$ticket->id,
                'ticket'
            );
        });

        return response()->json([
            'message' => 'Status tiket berhasil diperbarui.',
            'data' => new TicketResource($ticket->fresh()),
        ]);
    }
}
