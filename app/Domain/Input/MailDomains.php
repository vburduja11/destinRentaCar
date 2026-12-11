<?php

namespace App\Domain\Input;

/** Can this domain receive email? (the "dns" half of email:rfc,dns). Real DNS in the app, a fake in tests. */
interface MailDomains
{
    public function accepts(string $domain): bool;
}
