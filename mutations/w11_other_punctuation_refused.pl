# rewrite: a text with punctuation the mask does not have is not read.
s~\[\$text, self::letters\(\$text\)\]~[\$text]~s;
