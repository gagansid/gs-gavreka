<?php

namespace Tests\Feature;

use App\Filament\Resources\ContactMessageHandlers\EditRecord as EditMessage;
use App\Mail\ContactReplyMail;
use App\Models\Activity;
use App\Models\ContactMessage;
use App\Models\ContactReply;
use App\Models\User;
use App\Services\ContactReplies;
use App\Services\SiteSettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/** Backlog point 10: replying to contact messages. */
class BacklogReplyTest extends TestCase
{
    use RefreshDatabase;

    private ContactMessage $message;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->withoutVite();
        Mail::fake();
        $this->message = ContactMessage::create(['name' => 'Tamu', 'email' => 'tamu@example.test', 'subject' => 'Kolaborasi', 'message' => "Halo\nApa kabar?"]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);

        return $user;
    }

    public function test_reply_is_unavailable_without_smtp(): void
    {
        $this->actingAs($this->user('Admin'));
        $this->assertFalse(ContactReplies::available());
        Livewire::test(EditMessage::class, ['record' => $this->message->id])->assertActionDisabled('reply');
        try {
            ContactReplies::send($this->message, 'Re', 'Isi');
            $this->fail('Replies need SMTP.');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
        Mail::assertNothingSent();
        $this->assertSame(0, ContactReply::count());
    }

    public function test_admin_sends_reply_which_is_stored_and_audited(): void
    {
        app(SiteSettings::class)->put('smtp_host', 'smtp.example.test', 'email');
        app(SiteSettings::class)->put('contact_email', 'info@example.test');
        $admin = $this->user('Admin');
        $this->assertTrue($admin->can('messages.reply'));
        $this->actingAs($admin);

        Livewire::test(EditMessage::class, ['record' => $this->message->id])
            ->mountAction('reply')->assertActionDataSet(['subject' => 'Re: Kolaborasi'])
            ->setActionData(['subject' => 'Re: Kolaborasi', 'body' => 'Terima kasih, kami akan menghubungi Anda.'])->callMountedAction()
            ->assertHasNoActionErrors()->assertNotified(__('editor.reply_sent'));

        Mail::assertSent(ContactReplyMail::class, fn ($mail) => $mail->hasTo('tamu@example.test') && $mail->hasReplyTo('info@example.test') && $mail->replySubject === 'Re: Kolaborasi');
        $reply = ContactReply::first();
        $this->assertTrue($reply->delivered);
        $this->assertSame($admin->id, $reply->created_by);
        $this->assertTrue(Activity::where('subject_id', $reply->id)->where('event', 'created')->exists());
        $this->get('/admin/contact-messages/'.$this->message->id.'/edit')->assertSee(__('editor.replies'))->assertSee('Terima kasih');
        $this->assertNotNull(ContactMessage::find($this->message->id)->contact_status_id, 'Status is not changed silently.');
    }

    public function test_reply_requires_permission(): void
    {
        app(SiteSettings::class)->put('smtp_host', 'smtp.example.test', 'email');
        $this->actingAs($this->user('Editor'));
        try {
            ContactReplies::send($this->message, 'Re', 'Isi');
            $this->fail('Reply requires permission.');
        } catch (HttpException|AuthorizationException) {
            Mail::assertNothingSent();
        }
    }
}
