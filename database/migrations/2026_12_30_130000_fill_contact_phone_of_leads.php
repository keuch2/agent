<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Leads created before the card took its data from WhatsApp: the contact
 * phone becomes the WhatsApp number (written as PhoneFormatter::contactPhone
 * does) and the name, the profile name. Only where the field is empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("
            UPDATE leads
               SET contact_phone = CASE WHEN telefono ~ '^595[0-9]{9}$'
                                        THEN '+595 ' || substr(telefono, 4, 3) || ' ' || substr(telefono, 7, 3) || ' ' || substr(telefono, 10)
                                        ELSE '+' || telefono END
             WHERE coalesce(contact_phone, '') = '' AND telefono ~ '^[0-9]+$'
        ");

        DB::statement("UPDATE leads SET name = profile_name WHERE coalesce(name, '') = '' AND coalesce(profile_name, '') <> ''");
    }

    public function down(): void
    {
        // What the team wrote afterwards cannot be told apart: nothing to undo.
    }
};
