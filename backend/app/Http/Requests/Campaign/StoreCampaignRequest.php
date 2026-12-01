<?php

namespace App\Http\Requests\Campaign;

use Illuminate\Foundation\Http\FormRequest;

class StoreCampaignRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'organization_id' => ['required', 'exists:organizations,id'],
            'agent_id' => ['required', 'exists:agents,id'],
            'name' => ['required', 'string', 'max:255'],
            'outbound_number' => ['required', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
            'contacts_file' => ['nullable', 'file', 'mimes:csv,txt'],
            'contacts' => ['nullable', 'array'],
        ];
    }

    public function extractContacts(): array
    {
        if ($this->hasFile('contacts_file')) {
            $file = $this->file('contacts_file');
            $handle = fopen($file->getRealPath(), 'r');
            if (! $handle) {
                return [];
            }

            $headers = fgetcsv($handle);
            if (! $headers) {
                fclose($handle);
                return [];
            }

            $headers = array_map(fn ($h) => strtolower(trim((string) $h)), $headers);
            $rows = [];

            while (($line = fgetcsv($handle)) !== false) {
                if (count($line) === 1 && trim((string) $line[0]) === '') {
                    continue;
                }
                $assoc = [];
                foreach ($headers as $i => $key) {
                    $assoc[$key] = $line[$i] ?? '';
                }
                $rows[] = $assoc;
            }

            fclose($handle);
            return $rows;
        }

        return $this->input('contacts', []);
    }
}
