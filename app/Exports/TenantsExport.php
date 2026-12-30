<?php

namespace App\Exports;

use App\Models\Tenant;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class TenantsExport implements FromQuery, WithHeadings, WithMapping, WithStyles, ShouldAutoSize, WithTitle
{
    public function __construct(private array $filters = []) {}

    public function title(): string
    {
        return 'Tenants';
    }

    public function query()
    {
        $q = Tenant::orderBy('name');

        if (!empty($this->filters['search'])) {
            $s = $this->filters['search'];
            $q->where(function ($sub) use ($s) {
                $sub->where('name', 'like', "%{$s}%")
                    ->orWhere('email', 'like', "%{$s}%")
                    ->orWhere('id_cr_number', 'like', "%{$s}%");
            });
        }

        // No view given means everyone: a plain export is the full register.
        if (in_array($this->filters['view'] ?? null, Tenant::VIEWS, true)) {
            $q->inView($this->filters['view']);
        }

        if (!empty($this->filters['tenant_type'])) {
            $q->where('tenant_type', $this->filters['tenant_type']);
        }

        if (!empty($this->filters['company_name'])) {
            $q->where('company_name', $this->filters['company_name']);
        }

        return $q;
    }

    /**
     * Ordering for the PDF of this list — see ListingPdf::fromExport().
     *
     * @return array<int, string>
     */
    public function pdfNaturalOrder(): array
    {
        return ['name'];
    }

    public function headings(): array
    {
        return ['Name', 'Tenant Type', 'Company Name', 'ID / CR Number', 'Phone', 'Email', 'Nationality / Country'];
    }

    public function pdfColumns(): array
    {
        return [
            'Name'                  => ['label' => 'NAME',    'align' => 'left', 'width' => 22],
            'Tenant Type'           => ['label' => 'TYPE',    'align' => 'left', 'width' => 11],
            'Company Name'          => ['label' => 'COMPANY', 'align' => 'left', 'width' => 20],
            'ID / CR Number'        => ['label' => 'ID / CR', 'align' => 'left', 'width' => 14],
            'Phone'                 => ['label' => 'PHONE',   'align' => 'left', 'width' => 14],
            'Nationality / Country' => ['label' => 'COUNTRY', 'align' => 'left', 'width' => 19],
        ];
    }

    public function map($row): array
    {
        return [
            $row->name,
            $row->tenant_type,
            $row->company_name,
            $row->id_cr_number,
            $row->phone,
            $row->email,
            $row->nationality_country,
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'color' => ['argb' => 'FF0B1120']], 'fill' => ['fillType' => 'solid', 'color' => ['argb' => 'FFE8B86D']]],
        ];
    }
}
