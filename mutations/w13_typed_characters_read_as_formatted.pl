# rewrite: a value stored as typed characters is read as if it had its literals.
s~self::is_raw\(\$config\) \? mask::apply_stored\(\$stored, \$masks\) : ~~s;
