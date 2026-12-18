<?php

namespace App\Models;

use Database\Factories\ComputerComponentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ComputerComponent extends Model
{
    /** @use HasFactory<ComputerComponentFactory> */
    use HasFactory;

    /**
     * Daftar kategori komponen komputer yang valid.
     *
     * @var list<string>
     */
    public const TYPES = [
        'CPU',
        'GPU',
        'RAM',
        'Motherboard',
        'Storage',
        'PSU',
        'Case',
        'Cooling',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'type',
        'price',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price' => 'integer',
        ];
    }
}
