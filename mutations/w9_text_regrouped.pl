# rewrite: text typed without a mask gets its punctuation in another place.
s~: self::keeps_punctuation\(\$before, \$after\)\);~: true);~s;
