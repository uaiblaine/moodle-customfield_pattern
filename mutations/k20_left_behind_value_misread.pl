# pattern::format_for_display(): a value with punctuation of its own is shown as the mask reads it.
s~ \|\| \(!mask::is_bare\(\$stored\) && !rewrite::says_the_same\(\$stored, \$fitted\['masked'\]\)\)~~s;
