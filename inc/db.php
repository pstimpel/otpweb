<?php

class Db
{
    /**
     * Deletes all totp entries from database
     *
     * @return bool True if success, otherwise false
     */
    public static function deleteAllEntries(): bool
    {
        global $db;
        $sql = "delete from totp";
        $stmt = $db->prepare($sql);
        if (!$stmt->execute()) {
            print_r($stmt->errorInfo());
            return false;
        } else {
            return true;
        }
    }

    /**
     * Deletes a single entry from database
     *
     * @param int $id id of the entry
     *
     * @return bool True if success, otherwise false
     */
    public static function deleteEntryById(int $id): bool
    {
        global $db;
        $sql = "delete from totp where totp_id=?";
        $stmt = $db->prepare($sql);
        $stmt->bindValue(1, $id);
        if (!$stmt->execute()) {
            print_r($stmt->errorInfo());
            return false;
        } else {
            return true;
        }
    }

    /**
     * Get a list of OTP token entries from database, specified by $id
     *
     * @param int $id id of the entry, could be 0 for all entries
     *
     * @return array Array of token entries, sorted by description
     *
     */
    public static function getOtpValues(int $id, bool $decrypt_secret = false): array
    {
        global $db;
        $icons=Otp::getIcons();
        $sql = "select * from totp where totp_id <> ?";
        if ($id > 0) {
            $sql = "select * from totp where totp_id = ?";
        }

        $stmt = $db->prepare($sql);
        $stmt->bindValue(1, $id);

        if (!$stmt->execute()) print_r($stmt->errorInfo());
        $totpValues = array();
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

            $tokenSecret_b32 = Crypt::decrypt($row['totp_secret_encrypted'], base64_decode($_SESSION['otp_pwd_hash']), base64_decode($row['totp_iv']));
            //$tokenSecret = Base32::encode($tokenSecret_b32);

            $description = Crypt::decrypt($row['totp_description'], base64_decode($_SESSION['otp_pwd_hash']), base64_decode($row['totp_description_iv']));

            $icon = Crypt::decrypt($row['totp_icon'], base64_decode($_SESSION['otp_pwd_hash']), base64_decode($row['totp_icon_iv']));

            $iconfile = $icon;

            if($icon == '' || !Otp::iconExists($icons, $icon)) {
                $icon = 'images/key.jpg';
            } else {
                $icon = Image::ICON_DIRECTORY . $icon;
            }

            $secret_decrypted_clear='';
            if($decrypt_secret) {
                $secret_decrypted_clear = Base32::encode($tokenSecret_b32);
            }

            //if decrypt failed, we need no array
            if(!is_null($description)) {

                $totp_description_b64 = $row['totp_description'];
                $totp_icon_b64 = $row['totp_icon'];

                $totp_description_iv_b64 = $row['totp_description_iv']; 
                $totp_icon_iv_b64 = $row['totp_icon_iv'];

                $version = $row['totp_version'];

                # we have a chance to migrate to the last token version here, if $row['totp_version'] is less than VERSION::TOKENVERSION 
                # and we should do this to keep the database secure
                # however, we should notify the user as well, so he could make a new backup.
                if($row['totp_version'] < Version::TOKENVERSION) {
                    
                    //keep the same IV fpr the secret 
                    $new_icon_iv = Crypt::createIV();
                    $new_icon_iv_b64 = base64_encode($new_icon_iv);

                    $new_description_iv = Crypt::createIV();
                    $new_description_iv_b64 = base64_encode($new_description_iv);
                    
                    $new_version = Version::TOKENVERSION;
                    
                    $password = base64_decode($_SESSION['otp_pwd_hash']);

                    $new_description_enc_b64 = Crypt::encrypt_base64(substr($description, 0, Otp::DESCRIPTION_LENGTH), $password, $new_description_iv);
                    $new_icon_enc_b64 = Crypt::encrypt_base64($iconfile, $password, $new_icon_iv);

                    if(!Db::dbUpdateTOTPEntry($row['totp_id'], $new_description_enc_b64, $new_icon_enc_b64, $new_description_iv_b64, $new_icon_iv_b64, $new_version)) {
                        // Handle update failure
                    }

                    //now prepare the display values. 
                    $totp_description_b64 = $new_description_enc_b64;
                    $totp_icon_b64 = $new_icon_enc_b64; 
                    $totp_icon_iv_b64 = $new_icon_iv_b64;
                    $totp_description_iv_b64 = $new_description_iv_b64;
                    $version = $new_version;

                    

                }

                array_push($totpValues, array(
                    'totp_id' => $row['totp_id'],
                    'totp_description' => $description,
                    'totp_icon' => $icon,
                    'totp_iv_b64' => $row['totp_iv'],
                    'totp_ts_hr' => date("Y-m-d H:i", strtotime($row['totp_ts'])),
                    'token' => (new Totp())->GenerateToken($tokenSecret_b32),
                    'totp_description_b64' => $totp_description_b64,
                    'totp_icon_b64' => $totp_icon_b64,
                    'totp_ts' => $row['totp_ts'],
                    'totp_secret_b64' => $row['totp_secret_encrypted'],
                    'totp_secret_b32'=>$secret_decrypted_clear,
                    'totp_icon_iv_b64' =>$totp_icon_iv_b64,
                    'totp_description_iv_b64' => $totp_description_iv_b64,
                    'totp_version' => $version
                ));
                
            } else {
                //decrypt failed, loggoff, destroy session.
                Session::logoff();
                
            }
        }

        return Otp::otpArraySort($totpValues, 'totp_description', 'SORT_ASC');

    }

    /**
     * Deliver single token
     *
     * @param int $id Id of totp entry
     *
     * @return string The token, '' in case of error
     */
    public static function getSingleToken(int $id): string
    {
        global $db;
        $sql = "select totp_secret_encrypted, totp_iv from totp where totp_id=?";
        $stmt = $db->prepare($sql);
        $stmt->bindValue(1, $id);

        $token = '';
        if (!$stmt->execute()) {
            print_r($stmt->errorInfo());
        } else {

            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

                $tokenSecret_b32 = Crypt::decrypt($row['totp_secret_encrypted'], base64_decode($_SESSION['otp_pwd_hash']), base64_decode($row['totp_iv']));

                //if decrypt failed, do not deliver any token
                if(is_null($tokenSecret_b32)) {
                    return '';
                }

                $token = (new Totp())->GenerateToken($tokenSecret_b32);

            }
        }
        return $token;
    }


    /**
     * Update description to a totp entry
     *
     * @param string $description_crypted_base64 Thedescription, encrypted, Base64 encoded
     * @param int $totp_id The ID of the totp entry
     *
     * @return bool True if success, otherwise failed
     */
    public static function updateDescription(string $description_crypted_base64, int $totp_id): bool
    {
        global $db;
        $sql = "update totp set totp_description=? where totp_id=?";
        $stmt = $db->prepare($sql);
        $stmt->bindValue(1, $description_crypted_base64);
        $stmt->bindValue(2, $totp_id);
        if (!$stmt->execute()) {
            print_r($stmt->errorInfo());
            return false;
        } else {
            return true;
        }

    }

    /**
     * Update Icon to a totp entry
     *
     * @param string $icon The icon, encrypted, Base64 encoded
     * @param int $totp_id The ID of the totp entry
     *
     * @return bool True if success, otherwise failed
     */
    public static function updateIcon(string $icon, int $totp_id): bool
    {
        global $db;
        $sql = "update totp set totp_icon=? where totp_id=?";
        $stmt = $db->prepare($sql);
        $stmt->bindValue(1, $icon);
        $stmt->bindValue(2, $totp_id);
        if (!$stmt->execute()) {
            print_r($stmt->errorInfo());
            return false;
        } else {
            return true;
        }

    }

    /**
     * Check if database is at most recent version, if not migrate
     *
     */
    public static function migrateDatabase():bool {
        global $user;
        $dbversion = Db::getLatestDBVersion();

        $loopCount = 0;

        while($dbversion < Version::DBVERSION_EXPECTED && $loopCount < 10) {
            $loopCount++;
            $res = Db::setupDBVersion($user, $dbversion + 1);
            if($res===false) {
                die("Migration of database failed");
            }
            $dbversion = Db::getLatestDBVersion();   // NEU: Version nach jedem Schritt neu lesen
        }
        if($dbversion < Version::DBVERSION_EXPECTED) {
            Session::logoff();
        }
        return true;
    }
    /**
     * Setup for database connectivty and structures
     *
     */
    public static function dbsetup()
    {
        global $db;

        if (!Image::checkIconFolder()) {
            die("Need to create folder " . Image::ICON_DIRECTORY . " and " . Image::ICON_DIRECTORY . "raw/, but could not");
        }

        if (!Image::checkUploadFolder()) {
            die("Need to create folder " . Image::UPLOAD_DIRECTORY . ", but could not");
        }

        if (file_exists(__DIR__ . '/../database.php')) {
            die("DB set already, abort!");
        }

        $fields = array('dbserver', 'dbport', 'dbname', 'dbuser', 'dbpass');
        foreach ($fields as $field) {
            if (!isset($_POST[$field])) {
                die("Missing data, please try again");
            }
            if (!is_string($_POST[$field])) {
                die("Missing data, please try again");
            }
            if (strlen($_POST[$field]) == 0) {
                die("Missing data, please try again");
            }
        }

        $dbserver = $_POST['dbserver'];
        $port = $_POST['dbport'];
        $dbname = $_POST['dbname'];
        $user = $_POST['dbuser'];
        $pass = $_POST['dbpass'];

        // Host: Name, IPv4 oder IPv6, keine ; oder Leerzeichen
        if (!preg_match('/^[A-Za-z0-9.\-:\[\]]{1,253}$/', $dbserver)) {
            die("Invalid database server");
        }
        if (!ctype_digit($port)) {
            die("Invalid port");
        }
        if ((int)$port < 1) {
            die("Invalid port");
        }
        if ((int)$port > 65535) {
            die("Invalid port");
        }
        // Datenbank: gültiger PostgreSQL-Bezeichner
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]{0,62}$/', $dbname)) {
            die("Invalid database name");
        }
        // User: Buchstabe oder _ am Anfang, danach auch Ziffern und -
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,62}$/', $user)) {
            die("Invalid database user");
        }
        // Passwort bleibt frei, var_export() in writeDBSetup() quotet korrekt

        try {
            $db = new PDO("pgsql:host=" . $dbserver . ";port=" . $port . ";dbname=" . $dbname, $user, $pass);
        } catch (PDOException $exception) {
            error_log("otpweb dbsetup: " . $exception->getMessage());
            die("Connection failed, please check if database is reachable, and database name and user exist");
        }

        $DBVersion = Db::getLatestDBVersion();
        if ($DBVersion >= 1) {
            die("We found a previous database and database entries, abort!");
        }

        $res = Db::setupDBVersion($user, 1);
        if ($res === false) {
            die("Creating database scheme failed, abort!");
        }

        // Konfiguration erst schreiben, wenn das Schema steht
        if (!Db::writeDBSetup($dbserver, $port, $dbname, $user, $pass)) {
            die("Could not write database.php, please check write permissions");
        }

        session_unset();
        session_destroy();

        header("Location: index.php");
        exit;
    }
    /**
     * Creates database.php file
     *
     * @param string $dbserver Hostaddress of database server
     * @param string $port Port of database server
     * @param string $dbname Databse name
     * @param string $user Username
     * @param string $pass Password
     *
     * @return bool True on success
     */
    public static function writeDBSetup(string $dbserver, string $port, string $dbname, string $user, string $pass): bool
    {
        try {
            $string = '<?php
    
            $dbserver=' . "'" . $dbserver . "'" . ';
            $port=' . "'" . $port . "'" . ';
            $dbname=' . "'" . $dbname . "'" . ';
            $user=' . "'" . $user . "'" . ';
            $pass=' . "'" . $pass . "'" . ';
            
            $db = new PDO("pgsql:host=" . $dbserver . ";port=" . $port . ";dbname=" . $dbname, $user, $pass);

            //$db->exec("set names ' . "'" . 'utf8' . "'" . '");
            
            ';
            $file = __DIR__ . '/../database.php';

            file_put_contents($file, $string);

            return true;
        } catch (Exception $ex) {
            echo $ex->getMessage();
            return false;
        }

    }

    /**
     * Query database structure version
     *
     * @return int version number of database structure
     */
    public static function getLatestDBVersion(): int
    {
        try {
            global $db;
            $sql = "select max(dbversion_number) as dbversion_number from dbversion";
            $stmt = $db->prepare($sql);

            if (!$stmt->execute()) print_r($stmt->errorInfo());
            $dbversion_number = 0;
            while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {

                $dbversion_number = $row['dbversion_number'];
            }
            return $dbversion_number;
        } catch (PDOException $exception) {
            return -1;
        }
    }

    /**
     * Create database scheme with given version
     *
     * @param string $dbowner The database user owning tables, indexes
     * @param int $dbversion The schema version to apply
     *
     * @return bool True if success
     */
    public static function setupDBVersion(string $dbowner, int $dbversion): bool
    {
        global $db;

        switch ($dbversion) {
            case 1:
                try {

                    $db->exec('CREATE TABLE IF NOT EXISTS public.totp
                    (
                        totp_id serial NOT NULL,
                        totp_description text NOT NULL,
                        totp_icon text NULL,
                        totp_ts timestamp without time zone NOT NULL,
                        totp_secret_encrypted text NOT NULL,
                        totp_iv text NOT NULL,
                        CONSTRAINT pkey_totp_id PRIMARY KEY (totp_id)
                    )
                    WITH (
                        OIDS = FALSE
                    )
                    TABLESPACE pg_default;');
                        $db->exec('ALTER TABLE IF EXISTS public.totp
                        OWNER to ' . $dbowner . ';');
                        $db->exec('CREATE INDEX IF NOT EXISTS idx_totp_totp_id
                        ON public.totp USING btree
                        (totp_id ASC NULLS LAST)
                        TABLESPACE pg_default;');

                        $db->exec('CREATE TABLE IF NOT EXISTS public.dbversion
                    (
                        dbversion_id serial NOT NULL,
                        dbversion_number integer NOT NULL,
                        CONSTRAINT pkey_dbversion_id PRIMARY KEY (dbversion_id)
                    )
                    WITH (
                        OIDS = FALSE
                    )
                    TABLESPACE pg_default;');
                        $db->exec('ALTER TABLE IF EXISTS public.dbversion
                    OWNER to ' . $dbowner . ';');

                    $db->exec('insert into dbversion (dbversion_number) values(1);');
                    return true;
                } catch (Exception $ex) {
                    echo $ex->getMessage();
                }
                break;
            case 2:
                try {
                    $db->exec('alter table totp add column totp_icon_iv text NULL;');

                    $db->exec('alter table totp add column totp_description_iv text NULL;');

                    $db->exec('update totp set totp_icon_iv=totp_iv;');

                    $db->exec('update totp set totp_description_iv=totp_iv;');

                    $db->exec('alter table totp alter column totp_icon_iv set not null;');

                    $db->exec('alter table totp alter column totp_description_iv set not null;');

                    $db->exec('alter table totp add column totp_version integer NOT NULL DEFAULT 1;');

                    $db->exec('update totp set totp_version=2;');

                    $db->exec('update dbversion set dbversion_number=2');
                    return true;
                } catch (Exception $ex) {
                    echo $ex->getMessage();
                }
                break;
            case 999999999: //template
                try {


                    $db->exec('update dbversion set dbversion_number=' . $dbversion);
                    return true;
                } catch (Exception $ex) {
                    echo $ex->getMessage();
                }
                break;
            default:

        }

        return false;

    }

    /**
     * Store TOTP entry
     *
     * @param string $description Description
     * @param string $icon Filename of icon
     * @param string $secret The secret provided by the TOTP consumer
     * @param string $iv The IV used to encrypt this secret
     * @param string $icon_iv The IV used to encrypt the icon
     * @param string $description_iv The IV used to encrypt the description
     * @param int $version The version of the token
     *
     * @return bool true if success
     */
    public static function dbStoreTOTPEntry(string $description, string $icon, string $secret, string $iv, string $icon_iv, string $description_iv, int $version): bool
    {
        global $db;
        $sql = "insert into totp (totp_description, totp_icon, totp_ts, totp_secret_encrypted, totp_iv, totp_icon_iv, totp_description_iv, totp_version) 
            values(?,?,now(),?,?,?,?,?)";
        $stmt = $db->prepare($sql);
        $stmt->bindValue(1, $description);
        $stmt->bindValue(2, $icon);
        $stmt->bindValue(3, $secret);
        $stmt->bindValue(4, $iv);
        $stmt->bindValue(5, $icon_iv);
        $stmt->bindValue(6, $description_iv);
        $stmt->bindValue(7, $version);
        if (!$stmt->execute()) {
            print_r($stmt->errorInfo());
            return false;
        }
        return true;
    }

        /**
     * Update TOTP entry
     *
     * @param string $description Description
     * @param string $icon Filename of icon
     * @param string $icon_iv The IV used to encrypt the icon
     * @param string $description_iv The IV used to encrypt the description
     * @param int $version The version of the token
     *
     * @return bool true if success
     */
    public static function dbUpdateTOTPEntry(int $totp_id, string $description, string $icon, string $description_iv, string $icon_iv, int $version): bool
    {
        global $db;
        $sql = "update totp set totp_description=?, totp_icon=?, totp_icon_iv=?, totp_description_iv=?, totp_version=? where totp_id=?";
        $stmt = $db->prepare($sql);
        $stmt->bindValue(1, $description);
        $stmt->bindValue(2, $icon);
        $stmt->bindValue(3, $icon_iv);
        $stmt->bindValue(4, $description_iv);
        $stmt->bindValue(5, $version);
        $stmt->bindValue(6, $totp_id);
        if (!$stmt->execute()) {
            print_r($stmt->errorInfo());
            return false;
        }
        return true;
    }

    /**
     * Store TOTP entry, but enrypted
     *
     * @param string $description_b64 Description
     * @param string $icon_b64 Filename of icon
     * @param string $secret_b64 The secret provided by the TOTP consumer
     * @param string $iv_b64 The IV used to encrypt this secret
     * @param string $ts The timestamp
     * @param string $icon_iv_b64 The IV used to encrypt the icon
     * @param string $description_iv_b64 The IV used to encrypt the description
     * @param int $version The version of the token
     *
     * @return bool true if success
     */
    public static function dbStoreTOTPEntry_raw(
        string $description_b64, string $icon_b64, string $ts, string $secret_b64, string $iv_b64, 
        string $icon_iv_b64, string $description_iv_b64, int $version
    ): bool
    {
        global $db;
        $sql = "insert into totp (totp_description, totp_icon, totp_ts, totp_secret_encrypted, totp_iv, totp_icon_iv, totp_description_iv, totp_version) 
            values(?,?,?,?,?,?,?,?)";
        $stmt = $db->prepare($sql);
        $stmt->bindValue(1, $description_b64);
        $stmt->bindValue(2, $icon_b64);
        $stmt->bindValue(3, $ts);
        $stmt->bindValue(4, $secret_b64);
        $stmt->bindValue(5, $iv_b64);
        $stmt->bindValue(6, $icon_iv_b64);
        $stmt->bindValue(7, $description_iv_b64);
        $stmt->bindValue(8, $version);
        if (!$stmt->execute()) {
            print_r($stmt->errorInfo());
            exit;
        }
        return true;
    }

}
