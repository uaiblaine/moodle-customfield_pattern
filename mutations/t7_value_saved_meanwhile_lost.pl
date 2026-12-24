# renormalise_values: the write ignores what another request saved meanwhile.
s~WHERE id = :id AND \{\$unchanged\}~WHERE id = :id AND (1 = 1 OR {\$unchanged})~s;
