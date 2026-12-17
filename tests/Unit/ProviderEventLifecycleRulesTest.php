<?php

namespace Tests\Unit;

use App\Models\Event;
use Tests\TestCase;

class ProviderEventLifecycleRulesTest extends TestCase
{
    public function test_event_can_be_edited_rules_by_status(): void
    {
        $this->assertTrue((new Event(['status' => 'draft']))->canBeEdited());
        $this->assertTrue((new Event(['status' => 'published']))->canBeEdited());
        $this->assertTrue((new Event(['status' => 'registration_closed']))->canBeEdited());
        $this->assertTrue((new Event(['status' => 'ongoing']))->canBeEdited());

        $this->assertFalse((new Event(['status' => 'completed']))->canBeEdited());
        $this->assertFalse((new Event(['status' => 'cancelled']))->canBeEdited());
    }

    public function test_event_can_be_cancelled_rules_by_status(): void
    {
        $this->assertTrue((new Event(['status' => 'draft']))->canBeCancelled());
        $this->assertTrue((new Event(['status' => 'published']))->canBeCancelled());
        $this->assertTrue((new Event(['status' => 'registration_closed']))->canBeCancelled());

        $this->assertFalse((new Event(['status' => 'ongoing']))->canBeCancelled());
        $this->assertFalse((new Event(['status' => 'completed']))->canBeCancelled());
        $this->assertFalse((new Event(['status' => 'cancelled']))->canBeCancelled());
    }

    public function test_event_publish_close_registration_and_draft_deletion_rules(): void
    {
        $draft = new Event(['status' => 'draft']);
        $published = new Event(['status' => 'published']);
        $closed = new Event(['status' => 'registration_closed']);

        $this->assertTrue($draft->canBePublished());
        $this->assertFalse($published->canBePublished());
        $this->assertFalse($closed->canBePublished());

        $this->assertTrue($published->canCloseRegistration());
        $this->assertFalse($draft->canCloseRegistration());
        $this->assertFalse($closed->canCloseRegistration());

        // Draft selalu dapat dihapus tanpa query peserta
        $this->assertTrue($draft->canBeDeleted());
    }
}
