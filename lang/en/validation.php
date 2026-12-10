<?php

/*
| Only the lines we change; Laravel merges them over its own (QA BUG-03).
| A photo refused by Livewire's temporary upload (field "files.0") or by PHP itself reads in plain words.
*/

return [
    'uploaded' => 'That photo did not upload. Check your connection and try again, or use a smaller photo.',

    'custom' => [
        'files.*' => [
            'max' => 'That photo is over 15 MB. Try a smaller one.',
            'uploaded' => 'That photo did not upload. Check your connection and try again, or use a smaller photo.',
        ],
    ],
];
