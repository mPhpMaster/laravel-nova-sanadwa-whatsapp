<?php

namespace MPhpMaster\NovaSanadwaWhatsApp\Policies;

/** Conversations start from messages, never by hand; update = close / reopen. */
class WhatsappConversationPolicy extends PermissionPolicy
{
    protected string $key = 'WhatsappConversation';

    public function create($user): bool { return false; }
}
