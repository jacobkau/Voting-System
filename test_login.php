<?php
$hash = '$2y$10$RUalRipTSV1redEbsXZMg.SdnPSJbGuyWr2Ep2JSVmi6/8AThGv/C';
$password = 'FSsLJLEkxBVs5cs'; 

if (password_verify($password, $hash)) {
    echo "Password is VALID!";
} else {
    echo "Password is INVALID.";
}
?>
