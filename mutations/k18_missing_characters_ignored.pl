# mask::apply(): punctuation that says characters are missing does not count.
s~\$lacking = !\$filled\['agrees'\] && ~\$lacking = false && ~s;
