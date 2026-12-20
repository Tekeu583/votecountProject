<?php

namespace App\Exports;

use App\Models\Election;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ResultsExport implements FromCollection, WithHeadings, WithMapping, WithStyles
{
    protected Election $election;

    public function __construct(Election $election)
    {
        $this->election = $election;
    }

    public function collection()
    {
        return $this->election->results()
            ->with('candidate.category')
            ->get()
            ->sortBy(fn ($result) => ($result->candidate?->category?->name ?? '').'|'.str_pad((string) $result->rank, 5, '0', STR_PAD_LEFT))
            ->values();
    }

    public function headings(): array
    {
        return [
            'Rang',
            'Candidat',
            'Catégorie',
            'Nombre de votes',
            'Pourcentage',
            'Score final',
        ];
    }

    public function map($result): array
    {
        return [
            $result->rank,
            $result->candidate->full_name,
            $result->candidate->category?->name,
            $result->total_votes,
            round($result->percentage, 2).'%',
            round($result->final_score, 2),
        ];
    }

    public function styles(Worksheet $sheet)
    {
        return [
            1 => ['font' => ['bold' => true]],
        ];
    }
}
