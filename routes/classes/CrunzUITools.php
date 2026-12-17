<?php

declare(strict_types=1);

namespace CrunzUI\Tools;

class CrunzUITools{

    //MB that must remain free on the disk after writing a file, if MIN_FREE_DISK_SPACE_MB is not set in .env
    private const DEFAULT_MIN_FREE_DISK_SPACE_MB = 10;

    public static function taskDirectoryRotator($base_path) {

        $dir_rotator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base_path));

        $aPATH = [];
        if(!empty($dir_rotator)){
            foreach ($dir_rotator as $path) {

                if (!$path->isDir()){
                    continue;
                }

                $path = (string)$path;
                $path = str_replace(['.','/.','/.','/..', $base_path], '', $path);

                if($path != '/'){
                    $path = rtrim($path, "/");
                }

                if(!in_array($path, $aPATH)){
                    $aPATH[] = $path;
                }
            }
        }

        return $aPATH;
    }

    /**
     * Returns the absolute path of a file or directory inside the tasks directory.
     * Paths that go outside the tasks directory are refused.
     */
    public static function tasksAbsolutePath(string $base_tasks_path, string $path): string {

        if(strpos($path, "\0") !== false || strpos($path, "\\") !== false || in_array('..', explode('/', $path), true)){
            throw new \Exception("ERROR - Task path out of range");
        }

        $path = trim(preg_replace('#/+#', '/', $path), '/');

        return rtrim($base_tasks_path, '/') . ($path === '' ? '' : '/' . $path);
    }

    /**
     * Checks that the file name ends with one of the accepted suffixes (e.g. Tasks.php, Tasks.arch)
     */
    public static function hasTaskSuffix(string $path, array $suffixes): bool {

        foreach($suffixes as $suffix){
            if(str_ends_with($path, $suffix)){
                return true;
            }
        }

        return false;
    }

    /**
     * Name of a temporary file in the same directory of the destination: the final rename is
     * atomic and needs no disk space. The name has no task suffix, so Crunz ignores it.
     */
    public static function tempPath(string $destination): string {
        return dirname($destination) . '/.crunzui_' . bin2hex(random_bytes(8)) . '.tmp';
    }

    /**
     * Checks that the disk has enough space for the bytes to write, plus a safety margin.
     */
    public static function checkDiskSpace(string $directory, int $bytes): void {

        $free_space = function_exists('disk_free_space') ? @disk_free_space($directory) : false;

        //Free space not available: the check on the written file remains
        if($free_space === false) return;

        //Missing or wrong value in .env: default value
        $margin_mb = trim($_ENV["MIN_FREE_DISK_SPACE_MB"] ?? '');
        $margin_mb = ctype_digit($margin_mb) ? (int)$margin_mb : self::DEFAULT_MIN_FREE_DISK_SPACE_MB;

        if($free_space < $bytes + $margin_mb * 1024 * 1024){
            throw new \Exception("ERROR - Not enough disk space, the original has not been modified (free: " . round($free_space / 1024) . " KB)");
        }
    }

    /**
     * Writes the content in a temporary file and checks that it has been completely written.
     * The destination file is not touched.
     */
    public static function stageFile(string $destination, string $content): string {

        self::checkDiskSpace(dirname($destination), strlen($content));

        $temp_path = self::tempPath($destination);

        $handle = @fopen($temp_path, 'xb');
        if($handle === false) throw new \Exception("ERROR - Destination directory not writable");

        $written = @fwrite($handle, $content);
        $complete = $written === strlen($content) && @fflush($handle) && @fsync($handle);
        $complete = @fclose($handle) && $complete;

        if(!$complete){
            @unlink($temp_path);
            throw new \Exception("ERROR - File not saved, the original has not been modified. Check the free disk space");
        }

        return $temp_path;
    }

    /**
     * Replaces the destination with the temporary file in a single operation.
     * If it fails the destination remains as it was.
     */
    public static function commitFile(string $temp_path, string $destination): void {

        clearstatcache();

        //Existing file: same permissions. New file: default permissions
        $permissions = is_file($destination) ? fileperms($destination) & 0777 : 0666 & ~umask();
        @chmod($temp_path, $permissions);

        if(!@rename($temp_path, $destination)){
            throw new \Exception("ERROR - File not saved, the original has not been modified");
        }
    }

    /**
     * Moves a file without copying it and without overwriting an existing one.
     */
    public static function moveFile(string $source, string $destination): void {

        clearstatcache();

        if(file_exists($destination)) throw new \Exception("ERROR - Destination file already exist (" . basename($destination) . ")");

        if(!@rename($source, $destination)){
            throw new \Exception("ERROR - Error moving file, the original has not been modified");
        }
    }

    /**
     * Saves a file: the previous one is replaced only when the new one is complete.
     * The optional check receives the path of the temporary file and throws an exception to refuse it.
     */
    public static function saveFile(string $file, string $content, ?callable $check = null): void {

        //If the file is a link, the linked file is saved
        $file = realpath($file) ?: $file;

        $temp_path = self::stageFile($file, $content);

        try {
            if($check !== null) $check($temp_path);

            self::commitFile($temp_path, $file);
        } finally {
            if(file_exists($temp_path)) unlink($temp_path);
        }
    }
}
