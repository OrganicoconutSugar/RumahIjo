<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Services\PortalActivity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OwnerTicketController extends Controller
{
    private const STATUS_LABELS = [
        'open' => 'Terbuka',
        'in_progress' => 'Sedang dikerjakan',
        'approved' => 'Disetujui',
        'rejected' => 'Ditolak',
        'resolved' => 'Selesai',
        'closed' => 'Ditutup',
    ];

    public function index(): Response
    {
        $tickets = DB::table('tickets')
            ->join('users', 'users.id', '=', 'tickets.user_id')
            ->orderByDesc('tickets.last_message_at')
            ->orderByDesc('tickets.id')
            ->select('tickets.*', 'users.name as tenant_name', 'users.email as tenant_email')
            ->get();

        $roomByUser = DB::table('tenancies')
            ->join('rooms', 'rooms.id', '=', 'tenancies.room_id')
            ->whereIn('tenancies.user_id', $tickets->pluck('user_id')->unique())
            ->where('tenancies.status', 'active')
            ->pluck('rooms.number', 'tenancies.user_id');

        $unreadByTicket = DB::table('ticket_messages')
            ->join('tickets', 'tickets.id', '=', 'ticket_messages.ticket_id')
            ->whereIn('ticket_messages.ticket_id', $tickets->pluck('id'))
            ->whereColumn('ticket_messages.sender_id', 'tickets.user_id')
            ->whereNull('ticket_messages.read_at')
            ->selectRaw('ticket_messages.ticket_id, count(*) as total')
            ->groupBy('ticket_messages.ticket_id')
            ->pluck('total', 'ticket_id');

        $mapped = $tickets->map(fn (object $t): array => [
            'id' => (int) $t->id,
            'user_id' => (int) $t->user_id,
            'tenant_name' => $t->tenant_name,
            'room_number' => $roomByUser[$t->user_id] ?? null,
            'subject' => $t->subject,
            'category' => $t->category,
            'priority' => $t->priority,
            'status' => $t->status,
            'last_message_at' => $t->last_message_at,
            'unread_count' => (int) ($unreadByTicket[$t->id] ?? 0),
        ]);

        return Inertia::render('Owner/Tickets', ['tickets' => $mapped]);
    }

    public function show(Ticket $ticket): Response
    {
        DB::table('ticket_messages')
            ->where('ticket_id', $ticket->id)
            ->where('sender_id', $ticket->user_id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        $tenant = DB::table('users')->where('id', $ticket->user_id)->first(['id', 'name', 'email', 'phone']);
        $roomNumber = DB::table('tenancies')
            ->join('rooms', 'rooms.id', '=', 'tenancies.room_id')
            ->where('tenancies.user_id', $ticket->user_id)
            ->where('tenancies.status', 'active')
            ->value('rooms.number');

        $messages = DB::table('ticket_messages')
            ->join('users', 'users.id', '=', 'ticket_messages.sender_id')
            ->where('ticket_id', $ticket->id)
            ->select('ticket_messages.*', 'users.name', 'users.role')
            ->orderBy('ticket_messages.id')
            ->get()
            ->map(function (object $m) use ($ticket): object {
                $paths = json_decode($m->attachments ?? '[]', true) ?: [];
                $m->attachments = array_map(
                    fn (int $index): string => URL::temporarySignedRoute('owner.ticket.attachment', now()->addMinutes(10), [
                        'ticket' => $ticket->id,
                        'message' => $m->id,
                        'index' => $index,
                    ]),
                    array_keys($paths)
                );

                return $m;
            });

        return Inertia::render('Owner/TicketDetail', [
            'ticket' => $ticket,
            'tenant' => [
                'id' => (int) $tenant->id,
                'name' => $tenant->name,
                'email' => $tenant->email,
                'phone' => $tenant->phone,
                'room_number' => $roomNumber,
            ],
            'messages' => $messages,
        ]);
    }

    public function message(Request $request, Ticket $ticket): RedirectResponse
    {
        $request->validate([
            'body' => 'required_without:attachments|nullable|string|max:5000',
            'attachments' => 'nullable|array|max:3',
            'attachments.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $paths = [];
        try {
            DB::transaction(function () use ($request, $ticket, &$paths): void {
                $locked = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
                foreach ($request->file('attachments', []) as $file) {
                    $paths[] = $file->store('ticket-attachments', 'local');
                }
                $message = TicketMessage::create([
                    'ticket_id' => $locked->id,
                    'sender_id' => $request->user()->id,
                    'body' => $request->input('body') ?: '',
                    'attachments' => $paths,
                ]);
                $locked->forceFill(['last_message_at' => now()])->save();
                PortalActivity::audit($request->user()->id, 'ticket.replied', 'ticket', $locked->id, ['last_message_at']);
                PortalActivity::notify(
                    (int) $locked->user_id,
                    'ticket-reply-'.$message->id,
                    'Balasan baru dari pemilik',
                    'Pemilik membalas tiket "'.$locked->subject.'".',
                    '/penyewa/tiket/'.$locked->id,
                    'ticket'
                );
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($paths);
            throw $e;
        }

        return back()->with('success', 'Balasan terkirim ke penyewa.');
    }

    public function updateStatus(Request $request, Ticket $ticket): RedirectResponse
    {
        $data = $request->validate([
            'status' => 'required|in:open,in_progress,approved,rejected,resolved,closed',
        ]);

        DB::transaction(function () use ($request, $ticket, $data): void {
            $item = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            $status = $data['status'];
            $item->forceFill([
                'status' => $status,
                'closed_at' => $status === 'closed' ? now() : null,
            ])->save();

            PortalActivity::audit($request->user()->id, 'ticket.status_updated', 'ticket', $item->id, ['status']);
            $label = self::STATUS_LABELS[$status] ?? $status;
            PortalActivity::notify(
                (int) $item->user_id,
                'ticket-status-'.$item->id.'-'.$status.'-'.now()->timestamp,
                'Status tiket diperbarui',
                'Tiket "'.$item->subject.'" kini berstatus '.$label.'.',
                '/penyewa/tiket/'.$item->id,
                'ticket'
            );
        });

        return back()->with('success', 'Status tiket diperbarui menjadi '.(self::STATUS_LABELS[$data['status']] ?? $data['status']).'.');
    }

    public function attachment(Ticket $ticket, int $message, int $index): StreamedResponse
    {
        $item = TicketMessage::where('ticket_id', $ticket->id)->findOrFail($message);
        $path = ($item->attachments ?? [])[$index] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response(
            $path,
            null,
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']
        );
    }
}
