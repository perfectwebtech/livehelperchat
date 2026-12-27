<?php

class erLhcoreClassFileUpload extends UploadHandler
{

    public $uploadedFile = false;

    protected function get_file_name($name, $type = null, $index = null, $content_range = null)
    {
        $name = sha1($name . erLhcoreClassModelForgotPassword::randomPassword(40) . time());
        return md5($this->get_unique_filename(
            $this->trim_file_name($name, $type, $index, $content_range),
            $type,
            $index,
            $content_range
        ));
    }

    protected function generate_response($content, $print_response = true)
    {
        parent::generate_response($content, false);
    }

    protected function handle_file_upload_parent($uploaded_file, $name, $size, $type, $error, $index, $content_range)
    {
        return parent::handle_file_upload(
            $uploaded_file, $name, $size, $type, $error, $index, $content_range
        );
    }

    protected function handle_file_upload($uploaded_file, $name, $size, $type, $error, $index = null, $content_range = null)
    {

        $matches = array();
        if (strpos($name, '.') === false && preg_match('/^image\/(gif|jpe?g|png)/', $type, $matches)) {
            $name = $uploadFileName = 'clipboard.' . $matches[1];
        } else {
            $uploadFileName = $name;
        }

        $file = parent::handle_file_upload(
            $uploaded_file, $name, $size, $type, $error, $index, $content_range
        );

        if (!preg_match($this->options['accept_file_types_lhc'], $uploadFileName)) {
            $file->error = $this->get_error_message('accept_file_types');
        }

        if (empty($file->error) && isset($this->options['antivirus']) && $this->options['antivirus'] !== false && is_object($this->options['antivirus']) && !$this->options['antivirus']->scan(realpath($this->options['upload_dir'] . $file->name))) {
            unlink($this->options['upload_dir'] . $file->name);
            erLhcoreClassFileUpload::removeRecursiveIfEmpty('var/', str_replace('var/', '', $this->options['upload_dir']));
            $file->error = 'Virus found in file!';
        }

        if (empty($file->error)) {
            $fileUpload = new erLhcoreClassModelChatFile();
            $fileUpload->size = $file->size;
            $fileUpload->type = $file->type;
            $fileUpload->name = $file->name;
            $fileUpload->date = time();
            $fileUpload->user_id = isset($this->options['user_id']) ? $this->options['user_id'] : 0;
            $fileUpload->upload_name = $name;
            $fileUpload->file_path = $this->options['upload_dir'];

            if (isset($this->options['chat']) && $this->options['chat'] instanceof erLhcoreClassModelChat) {
                $fileUpload->chat_id = $this->options['chat']->id;
            } elseif (isset($this->options['online_user']) && $this->options['online_user'] instanceof erLhcoreClassModelChatOnlineUser) {
                $fileUpload->online_user_id = $this->options['online_user']->id;
            }

            $matches = array();
            if (strpos($name, '.') === false && preg_match('/^image\/(gif|jpe?g|png)/', $fileUpload->type, $matches)) {
                $fileUpload->extension = strtolower($matches[1]);
            } else {
                $partsFile = explode('.', $fileUpload->upload_name);
                $fileUpload->extension = strtolower(end($partsFile));
            }
            $fileUpload->extension = substr(preg_replace('/[^a-zA-Z0-9]/', '', (string)$fileUpload->extension), 0, 10);

            // Store the type detected from the content, never the uploader's claim.
            try {
                $fileUpload->type = self::verifyContentType($fileUpload->file_path_server, $fileUpload->extension);
            } catch (Exception $e) {
                @unlink($fileUpload->file_path_server);
                $file->error = $e->getMessage();
                $this->uploadedFile = $file;
                return $file;
            }

            if ($fileUpload->extension == 'svg') {
                erLhcoreClassFileUploadAdmin::cleanSVG($fileUpload->file_path_server);
                $file->size = $fileUpload->size = filesize($fileUpload->file_path_server);
            }

            if (isset($this->options['remove_meta']) && $this->options['remove_meta'] == true && in_array($fileUpload->extension, array('jfif','jpg', 'jpeg', 'png', 'gif'))) {
                erLhcoreClassFileUploadAdmin::removeExif($fileUpload->file_path_server, $fileUpload->file_path_server . '_exif');
                unlink($fileUpload->file_path_server);
                rename($fileUpload->file_path_server . '_exif', $fileUpload->file_path_server);
                $fileUpload->size = filesize($fileUpload->file_path_server);
            }

            $fileUpload->saveThis();

            $file->id = $fileUpload->id;

            if (isset($this->options['chat']) && $this->options['chat'] instanceof erLhcoreClassModelChat) {
                // Chat assign
                $chat = $this->options['chat'];

                // Format message
                $msg = new erLhcoreClassModelmsg();
                $msg->msg = '[file=' . $file->id . '_' . $fileUpload->security_hash . ']';
                $msg->chat_id = $chat->id;
                $msg->user_id = isset($this->options['user_id']) ? $this->options['user_id'] : 0;

                // We save instantly as message only visitors files
                if ($msg->user_id == 0 || (isset($this->options['as_form']) && $this->options['as_form'] == true)) {

                    $chat->last_user_msg_time = $msg->time = time();

                    erLhcoreClassChat::getSession()->save($msg);

                    // Set last message ID
                    if ($chat->last_msg_id < $msg->id) {
                        $chat->last_msg_id = $msg->id;
                    }

                    if ($msg->user_id == 0) {
                        if ($chat->gbot_id > 0 && (!isset($chat->chat_variables_array['gbot_disabled']) || $chat->chat_variables_array['gbot_disabled'] == 0)) {
                            erLhcoreClassGenericBotWorkflow::userMessageAdded($chat, $msg);
                        }
                        $chat->has_unread_messages = 1;
                    }

                    $chat->updateThis(array('update' => array('last_user_msg_time','last_msg_id','has_unread_messages')));

                    erLhcoreClassChatEventDispatcher::getInstance()->dispatch('chat.addmsguser',array('file' => $fileUpload, 'msg' => & $msg, 'chat' => & $chat));
                }
            }

            $this->uploadedFile = $fileUpload;
        } else {
            $this->uploadedFile = $file;
        }

        return $file;
    }

    public function delete($print_response = true)
    {
        return false;
    }

    /**
     * Content types that a browser could run as a page or a program. They are
     * only accepted when the file's own extension says so (and only if the
     * administrator allowed that extension).
     */
    public static $activeContentTypes = array(
        'text/html' => array('html', 'htm'),
        'application/xhtml+xml' => array('xhtml'),
        'text/javascript' => array('js', 'mjs'),
        'application/javascript' => array('js', 'mjs'),
        'application/x-php' => array('php'),
        'text/x-php' => array('php'),
        'application/x-httpd-php' => array('php'),
        'text/x-shellscript' => array('sh'),
        'application/x-sh' => array('sh'),
        'application/x-msdownload' => array('exe', 'dll', 'msi'),
        'application/x-dosexec' => array('exe', 'dll', 'msi'),
        'application/x-executable' => array(),
        'application/x-sharedlib' => array(),
        'application/x-mach-binary' => array(),
    );

    /**
     * Extensions that are displayed inline and the content types they must have.
     */
    public static $inlineImageTypes = array(
        'jpg' => array('image/jpeg'),
        'jpeg' => array('image/jpeg'),
        'jfif' => array('image/jpeg'),
        'png' => array('image/png'),
        'gif' => array('image/gif'),
        'webp' => array('image/webp'),
        'bmp' => array('image/bmp', 'image/x-ms-bmp'),
        'heic' => array('image/heic', 'image/heif'),
        'svg' => array('image/svg+xml', 'text/xml', 'application/xml', 'text/plain'),
        'svgz' => array('image/svg+xml', 'application/gzip', 'application/x-gzip'),
    );

    /**
     * Pure decision for verifyContentType(): does content of type $detected
     * belong in a file with this extension?
     */
    public static function contentMatchesExtension($detected, $extension)
    {
        $detected = strtolower(trim((string)$detected));
        $extension = strtolower((string)$extension);
        $aliases = array('image/jpg' => 'image/jpeg', 'image/pjpeg' => 'image/jpeg', 'image/x-png' => 'image/png');
        if (isset($aliases[$detected])) {
            $detected = $aliases[$detected];
        }

        // Images are shown inline: the content has to be that kind of image.
        if (isset(self::$inlineImageTypes[$extension])) {
            return in_array($detected, self::$inlineImageTypes[$extension], true);
        }

        // Anything a browser could execute only under its own extension.
        if (isset(self::$activeContentTypes[$detected])) {
            return in_array($extension, self::$activeContentTypes[$detected], true);
        }

        return true;
    }

    /**
     * Checks an uploaded file by its content (not the browser-supplied
     * Content-Type, which the uploader controls) and returns the type to store.
     * Upstream 6c3231e70 compares against a fixed extension map; this keeps
     * office formats and other types the map does not list working.
     *
     * @throws Exception when the content does not fit the extension
     */
    /**
     * Type detected from the content, or false when it cannot be detected.
     */
    public static function verifyContentTypeSafe($path)
    {
        if (!function_exists('finfo_open') || !is_file($path)) {
            return false;
        }
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detected = $finfo !== false ? finfo_file($finfo, $path) : false;
        if ($finfo !== false) {
            finfo_close($finfo);
        }
        if (!is_string($detected) || $detected === '' || $detected === 'application/octet-stream') {
            return false;
        }
        return strtolower($detected);
    }

    public static function verifyContentType($path, $extension)
    {
        if (!function_exists('finfo_open') || !is_file($path)) {
            return 'application/octet-stream';
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $detected = $finfo !== false ? finfo_file($finfo, $path) : false;
        if ($finfo !== false) {
            finfo_close($finfo);
        }

        if ($detected === false || $detected === '') {
            return 'application/octet-stream';
        }

        if (!self::contentMatchesExtension($detected, $extension)) {
            throw new Exception('The file content does not match its extension.');
        }

        return strtolower($detected) === 'image/jpg' ? 'image/jpeg' : strtolower($detected);
    }

    public static function mkdirRecursive($path, $chown = false, $wwwUser = 'apache', $wwwUserGroup = 'apache')
    {
        $partsPath = explode('/', $path);
        $pathCurrent = '';

        foreach ($partsPath as $key => $path) {
            $pathCurrent .= $path . '/';
            if (!is_dir($pathCurrent)) {
                mkdir($pathCurrent, 0755);
                if ($chown == true) {
                    chown($pathCurrent, $wwwUser);
                    chgrp($pathCurrent, $wwwUserGroup);
                }
            }
        }
    }

    public static function hasFiles($sourceDir)
    {
        if (!is_dir($sourceDir)) {
            return true;
        }

        $elements = array();
        $d = @dir($sourceDir);
        if (!$d) {
            return true;
        }

        while (($entry = $d->read()) !== false) {
            if ($entry == '.' || $entry == '..') {
                continue;
            }

            return true;
        }

        return false;
    }

    /**
     * Cleans a file name supplied by a visitor, a webhook or an API client: no HTML, quotes, path
     * separators or control characters.
     */
    public static function sanitizeUploadName($name, $maxLength = 250)
    {
        // Encoded payloads (&lt; &#47;) are cleaned as well, invalid UTF-8 is dropped
        $name = html_entity_decode((string)$name, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $name = strip_tags(mb_convert_encoding($name, 'UTF-8', 'UTF-8'));
        $name = (string)preg_replace('/[\x00-\x1F\x7F<>"\'`\\\\\/:*?|{}]/u', '', $name);
        $name = trim((string)preg_replace('/\s+/u', ' ', $name));
        $name = rtrim((string)preg_replace('/\.{2,}/', '.', $name), '. ');

        // The end is kept, it holds the extension
        if (mb_strlen($name) > $maxLength) {
            $name = trim(mb_substr($name, -$maxLength));
        }

        return $name === '' || $name[0] === '.' ? 'file' . $name : $name;
    }

    public static function removeRecursiveIfEmpty($basePath, $removePath)
    {
        $removePath = trim($removePath, '/');
        $partsRemove = explode('/', $removePath);

        $pathElementsCount = count($partsRemove);
        foreach ($partsRemove as $part) {
            // We found some files/folders, so we have to exit
            if (self::hasFiles($basePath . implode('/', $partsRemove)) === true) {
                return;
            } else {
                //Folder is empty, delete this folder
                @rmdir($basePath . implode('/', $partsRemove));
            }
            array_pop($partsRemove);
        }
    }
}

?>