<?php

namespace Modules\Cms\Services;

use App\Events\ContactMessageReceived;
use Modules\Cms\Models\Contact;

// Parity port of Marvel\Database\Repositories\ContactRepository
// (legacy packages/marvel/src/Database/Repositories/ContactRepository.php lines 42-90).
class ContactService
{
    /**
     * @param  array<string, mixed>  $data  name, email, subject, message
     */
    public function saveContact(array $data): Contact
    {
        /** @var Contact $contact */
        $contact = Contact::create($data);
        ContactMessageReceived::dispatch($contact);

        return $contact;
    }

    public function markAsRead(int|string $id): Contact
    {
        $contact = Contact::query()->findOrFail($id);
        $contact->is_read = true;
        $contact->save();

        return $contact;
    }

    /**
     * Legacy stores the reply as a new row flagged is_replay (no mail is sent) and returns it.
     *
     * @param  array<string, mixed>  $data  subject, message
     */
    public function replyContact(array $data, int|string $id): Contact
    {
        $contact = Contact::query()->findOrFail($id);

        /** @var Contact $reply */
        $reply = Contact::create([
            'name' => $contact->name,
            'email' => $contact->email,
            'subject' => $data['subject'],
            'message' => $data['message'],
            'is_read' => true,
            'is_replay' => true,
        ]);

        return $reply;
    }

    public function deleteAll(): int
    {
        return Contact::query()->update(['deleted_at' => now()]);
    }

    public function deleteAllRead(): int
    {
        return Contact::query()->where('is_read', true)->update(['deleted_at' => now()]);
    }
}
