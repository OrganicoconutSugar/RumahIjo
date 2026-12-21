<?php

namespace App\Http\Controllers;

use App\Models\TenantProfile;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Services\PortalActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;

class TenantPortalController extends Controller
{
    private function tenancy(Request $request)
    {
        return DB::table('tenancies')
            ->join('rooms', 'rooms.id', '=', 'tenancies.room_id')
            ->join('room_types', 'room_types.id', '=', 'rooms.room_type_id')
            ->where('tenancies.user_id', $request->user()->id)
            ->whereIn('tenancies.status', ['active', 'pending'])
            ->orderByRaw("case when tenancies.status = 'active' then 0 else 1 end")
            ->orderByDesc('tenancies.id')
            ->select('tenancies.*', 'rooms.number', 'rooms.floor', 'room_types.name as room_type', 'room_types.facilities')
            ->first();
    }

    private function invoices(Request $request)
    {
        return DB::table('invoices')->join('tenancies', 'tenancies.id', '=', 'invoices.tenancy_id')->where('tenancies.user_id', $request->user()->id)->select('invoices.*')->orderByDesc('due_date')->get();
    }

    public function show(Request $request, string $page)
    {
        abort_unless(in_array($page, ['dashboard', 'kalender', 'kamar', 'biodata', 'pembayaran', 'tiket', 'pengaturan']), 404);
        $user = $request->user();
        $model = TenantProfile::where('user_id', $user->id)->first();
        $profile = null;
        if ($model) {
            Gate::authorize('view', $model);
            $profile = $model->toArray();
            $nik = $model->nik;
            $profile['nik_masked'] = $nik ? substr($nik, 0, 4).'••••••••'.substr($nik, -4) : null;
            $profile['ktp_url'] = $model->ktp_path ? URL::temporarySignedRoute('tenant.ktp', now()->addMinutes(10)) : null;
            $profile['ktp_is_image'] = $model->ktp_path && in_array(strtolower(pathinfo($model->ktp_path, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png'], true);
        }
        $tickets = DB::table('tickets')->where('user_id', $user->id)->orderByDesc('last_message_at')->get();
        $unread = DB::table('ticket_messages')->whereIn('ticket_id', $tickets->pluck('id'))->where('sender_id', '!=', $user->id)->whereNull('read_at')->selectRaw('ticket_id, count(*) as total')->groupBy('ticket_id')->pluck('total', 'ticket_id');
        foreach ($tickets as $ticket) {
            $ticket->unread_count = (int) ($unread[$ticket->id] ?? 0);
        }

        return Inertia::render('Dashboard', ['events' => $page === 'kalender' ? DB::table('calendar_events')->where('user_id', $user->id)->orderBy('starts_at')->get() : [], 'page' => $page, 'user' => $user->portalData(), 'tenancy' => $this->tenancy($request), 'profile' => $profile, 'completion' => $model?->completion($user) ?? 0, 'invoices' => $this->invoices($request), 'tickets' => $tickets, 'announcements' => DB::table('announcements')->where('published_at', '<=', now())->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->orderByDesc('published_at')->limit(3)->get()]);
    }

    public function ktp(Request $request)
    {
        $profile = TenantProfile::where('user_id', $request->user()->id)->firstOrFail();
        Gate::authorize('view', $profile);
        abort_unless($profile->ktp_path && Storage::disk('local')->exists($profile->ktp_path), 404);

        return Storage::disk('local')->response($profile->ktp_path, 'ktp.'.pathinfo($profile->ktp_path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function avatar(Request $request)
    {
        $path = $request->user()->avatar_path;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function avatarUpload(Request $request)
    {
        $request->validate(['avatar' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048|dimensions:max_width=4096,max_height=4096']);
        $image = imagecreatefromstring($request->file('avatar')->get());
        abort_unless($image, 422);
        $image = $this->applyExifOrientation($image, $request->file('avatar')->getRealPath());
        $w = imagesx($image);
        $h = imagesy($image);
        $size = min($w, $h);
        $square = imagecreatetruecolor(400, 400);
        imagefill($square, 0, 0, imagecolorallocate($square, 255, 255, 255));
        imagecopyresampled($square, $image, 0, 0, (int) (($w - $size) / 2), (int) (($h - $size) / 2), 400, 400, $size, $size);
        ob_start();
        imagejpeg($square, null, 88);
        $bytes = ob_get_clean();
        imagedestroy($square);
        imagedestroy($image);
        $path = 'avatars/'.Str::uuid().'.jpg';
        Storage::disk('local')->put($path, $bytes);
        $old = $request->user()->avatar_path;
        try {
            DB::transaction(function () use ($request, $path) {
                $request->user()->forceFill(['avatar_path' => $path])->save();
                PortalActivity::audit($request->user()->id, 'account.avatar_updated', 'user', $request->user()->id, ['avatar_path']);
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($path);
            throw $e;
        }if ($old) {
            Storage::disk('local')->delete($old);
        }

        return back()->with('success', 'Foto profil berhasil diperbarui.');
    }

    /**
     * Putar foto sesuai orientasi EXIF dari kamera agar foto HP tidak tampil miring.
     */
    private function applyExifOrientation(\GdImage $image, string $path): \GdImage
    {
        $orientation = 1;
        if (function_exists('exif_read_data') && @exif_imagetype($path) === IMAGETYPE_JPEG) {
            $orientation = (int) (@exif_read_data($path)['Orientation'] ?? 1);
        }
        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
        if ($rotated !== $image && $rotated !== false) {
            imagedestroy($image);

            return $rotated;
        }

        return $image;
    }

    public function ticket(Request $request, Ticket $ticket)
    {
        Gate::authorize('view', $ticket);
        DB::table('ticket_messages')->where('ticket_id', $ticket->id)->where('sender_id', '!=', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);
        $messages = DB::table('ticket_messages')->join('users', 'users.id', '=', 'ticket_messages.sender_id')->where('ticket_id', $ticket->id)->select('ticket_messages.*', 'users.name')->orderBy('ticket_messages.id')->get()->map(function ($m) use ($ticket) {
            $paths = json_decode($m->attachments ?? '[]', true);
            $m->attachments = array_map(fn ($index) => URL::temporarySignedRoute('tenant.ticket.attachment', now()->addMinutes(10), ['ticket' => $ticket->id, 'message' => $m->id, 'index' => $index]), array_keys($paths));

            return $m;
        });

        return Inertia::render('Ticket', ['ticket' => $ticket, 'messages' => $messages, 'user' => $request->user()->portalData(), 'canReopen' => $ticket->status === 'closed' && $ticket->closed_at?->betweenIncluded(now()->subDays(7), now())]);
    }

    public function createTicket(Request $request)
    {
        $data = $request->validate([
            'subject' => 'required|string|max:150',
            'category' => 'required|in:Fasilitas,Pembayaran,Kebersihan,Perpanjangan,Lainnya',
            'priority' => 'required|in:normal,tinggi',
            'body' => 'required|string|max:5000',
            'attachments' => 'nullable|array|max:3',
            'attachments.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);
        $paths = [];
        try {
            $ticket = DB::transaction(function () use ($request, $data, &$paths) {
                foreach ($request->file('attachments', []) as $file) {
                    $paths[] = $file->store('ticket-attachments', 'local');
                }
                $ticket = Ticket::create([
                    'user_id' => $request->user()->id,
                    'subject' => $data['subject'],
                    'category' => $data['category'],
                    'priority' => $data['priority'],
                    'status' => 'open',
                    'last_message_at' => now(),
                ]);
                TicketMessage::create([
                    'ticket_id' => $ticket->id,
                    'sender_id' => $request->user()->id,
                    'body' => $data['body'],
                    'attachments' => $paths,
                ]);

                return $ticket;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($paths);
            throw $e;
        }

        return redirect('/penyewa/tiket/'.$ticket->id);
    }

    public function message(Request $request, Ticket $ticket)
    {
        Gate::authorize('update', $ticket);
        $request->validate(['body' => 'required_without:attachments|nullable|string|max:5000', 'attachments' => 'nullable|array|max:3', 'attachments.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120']);
        $paths = [];
        try {
            DB::transaction(function () use ($request, $ticket, &$paths) {
                $locked = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
                abort_if($locked->status === 'closed', 422, 'Tiket sudah ditutup.');
                foreach ($request->file('attachments', []) as $file) {
                    $paths[] = $file->store('ticket-attachments', 'local');
                }TicketMessage::create(['ticket_id' => $ticket->id, 'sender_id' => $request->user()->id, 'body' => $request->input('body') ?: '', 'attachments' => $paths]);
                $locked->forceFill(['last_message_at' => now()])->save();
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($paths);
            throw $e;
        }

        return back();
    }

    public function attachment(Request $request, Ticket $ticket, int $message, int $index)
    {
        Gate::authorize('view', $ticket);
        $item = TicketMessage::where('ticket_id', $ticket->id)->findOrFail($message);
        $path = ($item->attachments ?? [])[$index] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function ticketStatus(Request $request, Ticket $ticket)
    {
        Gate::authorize('update', $ticket);
        $data = $request->validate(['status' => 'required|in:open,closed']);
        DB::transaction(function () use ($ticket, $data, $request) {
            $item = Ticket::whereKey($ticket->id)->lockForUpdate()->firstOrFail();
            if ($data['status'] === 'open') {
                abort_unless($item->status === 'closed' && $item->closed_at?->betweenIncluded(now()->subDays(7), now()), 422);
            } else {
                abort_if($item->status === 'closed', 422);
            }$item->forceFill(['status' => $data['status'], 'closed_at' => $data['status'] === 'closed' ? now() : null])->save();
            PortalActivity::audit($request->user()->id, 'ticket.status_updated', 'ticket', $item->id, ['status']);
        });

        return back();
    }

    public function settings(Request $request)
    {
        $data = $request->validate(['theme' => 'required|in:light,dark,system', 'email_invoice_notifications' => 'required|boolean', 'email_ticket_notifications' => 'required|boolean']);
        $request->user()->forceFill($data)->save();

        return back()->with('success', 'Pengaturan tersimpan.');
    }

    public function theme(Request $request)
    {
        $data = $request->validate(['theme' => 'required|in:light,dark,system']);
        $request->user()->forceFill($data)->save();

        return back();
    }

    public function password(Request $request)
    {
        $data = $request->validate(['current_password' => 'required|current_password', 'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers(), 'different:current_password']]);
        DB::transaction(function () use ($request, $data) {
            $request->user()->forceFill(['password' => Hash::make($data['password']), 'must_change_password' => false])->save();
            PortalActivity::audit($request->user()->id, 'account.password_changed', 'user', $request->user()->id, ['password']);
        });
        $request->session()->regenerate();

        return back()->with('success', 'Password berhasil diubah.');
    }

    public function readNotification(Request $request, string $notification)
    {
        $item = $request->user()->notifications()->where('id', $notification)->firstOrFail();
        $item->markAsRead();

        return back();
    }
}
