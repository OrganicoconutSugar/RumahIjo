<?php

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (int) $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'phone' => $this->phone,
            'is_active' => (bool) $this->is_active,
            'must_change_password' => (bool) $this->must_change_password,
            'theme' => $this->theme,
            'locale' => $this->locale,
            'email_invoice_notifications' => (bool) $this->email_invoice_notifications,
            'email_ticket_notifications' => (bool) $this->email_ticket_notifications,
            'last_login_at' => $this->last_login_at,
        ];
    }
}
