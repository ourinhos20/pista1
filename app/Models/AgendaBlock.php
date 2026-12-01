<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Dia fechado na agenda: o dia todo, só para serviços ou só para orçamentos. */
class AgendaBlock extends Model
{
    /** a data fica como texto 'AAAA-MM-DD' (igual no SQLite e no MySQL) */
    protected $fillable = ['date', 'scope', 'reason', 'created_by'];
}
