# rewrite: only the letters and digits of the shown text are read, never its punctuation.
s~\[\$text, self::letters\(\$text\)\]~[self::letters(\$text)]~s;
