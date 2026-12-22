<?php
declare(strict_types=1);

namespace LitePlugin\Zoom;

/** Everything the plugin needs from Zoom. ZoomApi talks to Zoom; PracticeZoom answers with stand-ins and never leaves this server. */
interface Meetings
{
    /** @param array{topic:string,agenda:string,starts_at:int,minutes:int} $m @return array{id:string,uuid:string} */
    public function create(array $m): array;

    /** @param array{topic:string,agenda:string,starts_at:int,minutes:int} $m */
    public function update(string $id, array $m): void;

    /** No error when it is already gone. */
    public function delete(string $id): void;

    /** Is the meeting running now? */
    public function running(string $id): bool;

    /** Short-lived link that starts the meeting as the host. Never store or print it. */
    public function startUrl(string $id): string;

    /** @return array{id:string,url:string} */
    public function register(string $id, string $email, string $first, string $last): array;

    /** @param 'approve'|'cancel' $action @param list<string> $registrants */
    public function setRegistrants(string $id, string $action, array $registrants): void;

    /** Every time the meeting ran. @return list<array{uuid:string,at:int}> */
    public function runs(string $id): array;

    /**
     * Zoom's participant report of one run (uuid) or of the latest run (meeting id); null = no report (yet).
     *
     * @return null|list<array{name:string,email:string,registrant_id:string,participant_id:string,joined_at:int,left_at:int}>
     */
    public function participants(string $idOrUuid): ?array;

    /** Finished cloud recordings. @return list<array{meeting_id:string,uuid:string,share_url:string,passcode:string,seconds:int,started_at:int,size:int}> */
    public function recordings(int $from, int $to): array;

    /** Viewers cannot download; anybody with link and passcode can play (needed for the player in the page). */
    public function lockRecording(string $uuid): void;

    /** @return list<array{id:string,type:string,size:int,ext:string,url:string}> */
    public function recordingFiles(string $uuid): array;

    /** Short-lived signed address of one recording file. */
    public function fileUrl(string $url): string;
}
