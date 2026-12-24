# mask::is_unfinished(): a value not separated as the mask is counts as its beginning.
s~!\$matches \|\| !\$separated \|\| ~!\$matches || ~s;
