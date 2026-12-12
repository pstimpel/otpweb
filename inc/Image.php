<?php

class Image
{
    /**
     * Where to upload Icons
     *
     **/
    public const UPLOAD_DIRECTORY = 'uploads/';

    /**
     * Where to read Icons from
     *
     **/
    public const ICON_DIRECTORY = 'icons/';

    /**
     * X and Y dimension of final icon
     *
     **/
    public const ICON_DIMENSION = 64;

    /**
     * Creates a single icon from name and base64 encoded stream
     *
     * @param string $iconname Filename of icon
     * @param string $iconstream_b64 Base64 encoded datastream of icon
     *
     * @return bool True on success, otherwise false
     */
    public static function createIconFromStream($iconname, $iconstream_b64) {
        if (!is_string($iconname)) {
            return false;
        }
        if (!self::isValidIconName($iconname)) {
            return false;
        }
        $data = base64_decode($iconstream_b64, true);
        if ($data === false) {
            return false;
        }
        if (@getimagesizefromstring($data) === false) {
            return false;
        }
        if (file_put_contents(self::ICON_DIRECTORY . $iconname, $data, LOCK_EX) === false) {
            return false;
        }
        return true;
    }

    /**
     * Delete all icons
     *
     * @return bool True on success, otherwise false
     */
    public static function deleteAllIcons():bool {
        $files = glob(self::ICON_DIRECTORY.'*');
        foreach($files as $file) {
            if(is_file($file)) {
                unlink($file);
            }
        }
        return true;
    }



    /**
     * Checks if the Upload folder exists
     *
     * @return bool True on success, otherwise false
     */
    public static function checkUploadFolder():bool {
        return self::checkIfFolderExists(self::UPLOAD_DIRECTORY);
    }

    /**
     * Checks if the Icon folders exists
     *
     * @return bool True on success, otherwise false
     */
    public static function checkIconFolder():bool {
        $r1 = self::checkIfFolderExists(self::ICON_DIRECTORY);
        $r2 = self::checkIfFolderExists(self::ICON_DIRECTORY."raw/");
        if($r1 && $r2) {
            return true;
        } else {
            return false;
        }

    }

    /**
     * Checks if a folder exists, creates it if missing
     *
     * @param string $folder The folder to check
     *
     * @return bool True on success, false if not existing and not possible to create
     */
    public static function checkIfFolderExists(string $folder):bool {
        if(!file_exists($folder)) {
            try {
                mkdir($folder, 0777);
            } catch (Exception $e) {
                echo $e->getMessage();
                return false;
            }
        }
        if(!is_writable($folder)) {
            return false;
        }
        return true;
    }

    /**
     * Picture upload
     *
     * receives jpg, png or gif, less than 20 MB, square, at least
     * ICON_DIMENSION of size. Resizes file if greater than ICON_DIMENSION px.
     * File will end up in ICON_DIRECTORY
     *
     * @return string Is OK on success, otherwise contains the error message
     */
    public static function picUpload():string
    {
        if (!self::checkIconFolder()) {
            return "Icon folders not existing";
        }
        if (!isset($_FILES['file']['tmp_name']) || !isset($_FILES['file']['error']) || !isset($_FILES['file']['size'])) {
            return "No file uploaded";
        }
        if ($_FILES['file']['error'] !== UPLOAD_ERR_OK) {
            return "Upload failed: " . $_FILES['file']['error'];
        }
        if ($_FILES['file']['size'] >= 20000000) {
            return "File too large";
        }

        //type and size from file content, not from browser
        $info = @getimagesize($_FILES['file']['tmp_name']);
        if ($info === false) {
            return "Invalid file";
        }
        $ending = '';
        if ($info[2] === IMAGETYPE_PNG) {
            $ending = 'png';
        }
        if ($info[2] === IMAGETYPE_JPEG) {
            $ending = 'jpg';
        }
        if ($info[2] === IMAGETYPE_GIF) {
            $ending = 'gif';
        }
        if ($ending === '') {
            return "Invalid file";
        }
        if ($info[0] < Image::ICON_DIMENSION || $info[1] < Image::ICON_DIMENSION || $info[0] != $info[1]) {
            return "File Dimensions don't fit, please resize your image to a minimum of ".Image::ICON_DIMENSION." x ".Image::ICON_DIMENSION." px., and make it square";
        }

        //filename created by server only
        $myfilename = bin2hex(random_bytes(8)) . '.' . $ending;

        //load directly from temp, never store the raw upload in webroot
        $image = new SimpleImage();
        $image->load($_FILES['file']['tmp_name']);
        if ($info[1] > Image::ICON_DIMENSION) {
            $image->resizeToHeight(Image::ICON_DIMENSION);
            $image->resizeToWidth(Image::ICON_DIMENSION);
        }
        //GD re-encodes the image
        $image->save(Image::ICON_DIRECTORY . $myfilename);
        return "OK";
    }

    /**
     * Checks if a given icon name is valid
     *
     * @param string $name The icon name to check
     *
     * @return bool True on success, otherwise false
     */
    public static function isValidIconName(string $name): bool {
        return (bool)preg_match('/^[a-z0-9][a-z0-9_-]{0,63}\.(png|jpe?g|gif)$/', $name);
    }

}