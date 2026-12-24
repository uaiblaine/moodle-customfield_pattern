# renormalise_values: a value an earlier mask stores is not looked for in the other shape of the current one.
s~\$readings \? \[pattern::STORE_MASKED, pattern::STORE_RAW\] : \[\]~\$readings ? null : []~s;
