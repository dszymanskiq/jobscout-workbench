<?php

namespace Database\Seeders;

use App\Enums\JobTypeKind;
use App\Models\JobType;
use Illuminate\Database\Seeder;

class JobTypeSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            '01' => ['Local IT', 'Software development, IT support, systems and ERP, infrastructure, and technical IT management. Verify the actual worksite.'],
            '02' => ['Local office work with automation potential', 'Orders, document workflows, complaints, reporting, planning, and office logistics. Capture a real duty and a possible automation idea as a candidate proposal.'],
            '03' => ['Project management and delivery', 'IT, digital, implementation, and business technology projects. Include relevant delivery, coordination, Product Owner, and Scrum Master roles.'],
            '04' => ['Business and systems analysis', 'Requirements, workshops, process modeling, integrations, and business applications. Verify the analysis responsibilities in the listing.'],
            '05' => ['PHP / Laravel / Vue', 'PHP backend with a preference for Laravel, plus relevant full-stack and technical lead roles. Record framework requirements and gaps.'],
            '06' => ['Applied AI development with Python', 'Practical AI applications and integrations, including agents, RAG, voice, or evaluation. Record specialist ML and commercial Python requirements.'],
            '07' => ['No-code / low-code automation', 'n8n, Make, Zapier, and relevant RPA or Power Platform roles involving workflows, APIs, or integrations.'],
            '08' => ['Operations management and coordination', 'Business operations, service delivery, operations leadership, and related coordination roles.'],
            '09' => ['IT management and coordination', 'IT or engineering leadership and coordination, including technical and organizational leads.'],
            '10' => ['Process improvement in non-tech organizations', 'ERP and CRM, implementations, planning, document workflows, and business operations across sectors such as retail, logistics, industry, and healthcare.'],
            '11' => ['Local recruiting contacts', 'Find recruiting email addresses published on official sites. Verify the local facility and a stated invitation for spontaneous applications or relevant roles. Exclude general inboxes and privacy addresses.'],
        ] as $key => [$name, $criteria]) {
            JobType::query()->firstOrCreate(['starter_key' => (string) $key], [
                'name' => $name,
                'kind' => (string) $key === '11' ? JobTypeKind::Contact : JobTypeKind::Vacancy,
                'criteria' => $criteria,
            ]);
        }
    }
}
