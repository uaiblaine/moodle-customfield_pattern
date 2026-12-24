# mask::first_fit(): a value without some literals is taken whatever its punctuation.
s~\$filled === null \|\| !\$filled\['agrees'\]~\$filled === null~s;
