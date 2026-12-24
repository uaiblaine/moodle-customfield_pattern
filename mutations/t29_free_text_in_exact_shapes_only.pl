# renormalise_values: text typed without a mask is read only in the exact shapes of the current one.
s~\$readings \? (\[pattern::STORE_MASKED, pattern::STORE_RAW\]) : \[\]~$1~s;
