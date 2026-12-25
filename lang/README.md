# Languages

Screen text and SMS text go through `t('English text')`. The English text is the key, so
English needs no file.

To add Swahili, create `lang/sw.php` that returns an array of `'English text' => 'Swahili text'`,
and make `Lang::current()` return the language the visitor chose. Any text missing from the
file falls back to English. Whether to launch in English, Swahili or both is still open.
