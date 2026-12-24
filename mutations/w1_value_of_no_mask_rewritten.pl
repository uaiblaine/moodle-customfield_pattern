# rewrite: settings in force without a mask rewrite a value too.
s~api::masks\(\$config\) \? (self::own_shape\(\$config, \$stored\)) : \$stored;~$1;~s;
