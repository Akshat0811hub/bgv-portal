<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Escalation extends Model
{
    public const LEVELS = [
        1 => [
            'badge'       => 'LEVEL 1 · DEDICATED SPOC',
            'name'        => 'Mrs. Diksha Suri',
            'designation' => 'Team Lead – Verification Operations',
            'phone'       => '+91-92117-11377',
            'email'       => 'diksha@orbitverify.com',
            'sla'         => '< 2 Hrs',
            'handles'     => 'Daily case initiation, interim reports, candidate follow-ups, insufficiency resolution & portal support.',
        ],
        2 => [
            'badge'       => 'LEVEL 2 · ESCALATION (VP OPS)',
            'name'        => 'Mr. Vishal Mittal',
            'designation' => 'Vice President – Verification Operations',
            'phone'       => '+91-77019-69169',
            'email'       => 'vishal@orbitverify.com',
            'sla'         => '< 4 Hrs',
            'handles'     => 'Priority / urgent TAT escalations, complex discrepancies, custom check pricing, SLAs & billing queries.',
        ],
        3 => [
            'badge'       => 'LEVEL 3 · EXECUTIVE (MD)',
            'name'        => 'Mr. Jinendra Jain',
            'designation' => 'Managing Director (M.D.)',
            'phone'       => '+91-80102-64508',
            'email'       => 'jinendra@orbitverify.com',
            'sla'         => 'Direct MD Desk',
            'handles'     => 'Strategic client governance, MSA/NDA compliance, unresolved escalations & executive reviews.',
        ],
    ];

    protected $fillable = [
        'client_organization_id', 'user_id', 'case_id',
        'level', 'contact_name', 'subject', 'message',
        'status', 'resolved_at',
    ];

    protected $casts = [
        'level'       => 'integer',
        'resolved_at' => 'datetime',
    ];

    public function clientOrganization()
    {
        return $this->belongsTo(ClientOrganization::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function bgvCase()
    {
        return $this->belongsTo(Cases::class, 'case_id');
    }

    public function levelMeta(): array
    {
        return self::LEVELS[$this->level] ?? self::LEVELS[1];
    }
}
