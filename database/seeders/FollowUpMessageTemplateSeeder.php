<?php

namespace Database\Seeders;

use App\Models\FollowUpMessageTemplate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class FollowUpMessageTemplateSeeder extends Seeder
{
    public function run(): void
    {
        if (FollowUpMessageTemplate::query()->exists()) {
            return;
        }

        foreach ($this->templates() as $index => $template) {
            FollowUpMessageTemplate::create([
                ...$template,
                'slug' => Str::slug($template['name']),
                'variables' => $this->extractVariables($template['message']),
                'status' => true,
                'sort_order' => $index + 1,
            ]);
        }
    }

    /** @return array<int, array<string, string>> */
    private function templates(): array
    {
        return [
            [
                'name' => 'First Contact Message',
                'type' => 'first_contact',
                'subject' => 'First contact',
                'message' => 'Hello {client_name}, ami {site_name} theke bolchi. Ami local business-er jonno professional website, admin panel, SEO setup, enquiry system and billing/CMS solution create kori. Apnar business-er jonno free demo dekhate pari.',
            ],
            [
                'name' => 'Demo Link Message',
                'type' => 'demo_link',
                'subject' => 'Demo link',
                'message' => 'Hello {client_name}, apnar business-er jonno demo link pathacchi: {demo_link}. Dekhe bolben kon type-er website/CMS apnar business-er jonno suitable hobe.',
            ],
            [
                'name' => 'Pricing Message',
                'type' => 'pricing',
                'subject' => 'Pricing details',
                'message' => 'Hello {client_name}, amader website/CMS package pricing ekhane dekhte parben: {pricing_link}. Apnar requirement bolle ami exact quotation/proposal ready kore dite parbo.',
            ],
            [
                'name' => 'Proposal Follow-up',
                'type' => 'proposal_followup',
                'subject' => 'Proposal follow-up',
                'message' => 'Hello {client_name}, apnar project-er proposal ready hoyeche. Proposal No: {proposal_no}. Estimated amount: {proposal_total}. Valid till: {proposal_validity_date}. Apni chaile ami details explain kore dite pari.',
            ],
            [
                'name' => 'Payment Reminder',
                'type' => 'payment_reminder',
                'subject' => 'Payment reminder',
                'message' => 'Hello {client_name}, project start korar jonno advance payment complete korle amra kaj start korte parbo. Payment terms proposal-e mention ache. Konodin start korte chan janaben.',
            ],
            [
                'name' => 'Content Collection',
                'type' => 'content_collection',
                'subject' => 'Content collection',
                'message' => 'Hello {client_name}, website/CMS-er kaj start korar jonno apnar logo, business details, images, services list, contact number, address, and social links lagbe. Egulo pathale amra design start korte parbo.',
            ],
            [
                'name' => 'Thank You',
                'type' => 'thank_you',
                'subject' => 'Thank you',
                'message' => 'Thank you {client_name}. Apnar project-er jonno amader choose korar jonno dhonnobad. Konorokom help lagle janaben.',
            ],
        ];
    }

    /** @return array<int, string> */
    private function extractVariables(string $message): array
    {
        preg_match_all('/\{([A-Za-z0-9_]+)\}/', $message, $matches);

        return collect($matches[1] ?? [])->unique()->values()->all();
    }
}
