<?php

namespace App\Http\Controllers\Site;

use App\Domain\Agency\IndexNow;
use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/** /indexnow-key.txt: proves to IndexNow that the key is ours (keyLocation). 404 until the agency sets a key. */
class IndexNowKeyController extends Controller
{
    public function __invoke(IndexNow $indexNow): Response
    {
        $key = $indexNow->key();
        abort_if($key === null, 404);

        return response($key, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
