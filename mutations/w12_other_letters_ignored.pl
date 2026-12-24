# rewrite: a letter beyond ASCII counts as punctuation.
s~\[\^\\p\{L\}\\p\{M\}\\p\{N\}\]\+/u~[^0-9A-Za-z]+/~s;
