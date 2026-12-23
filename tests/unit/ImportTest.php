<?php
/** CSV import of students: tolerant of formats, strict about duplicates, never stops on one bad row. */
final class ImportTest extends DbTestCase {
    private function csv(string $content): string { $f = tempnam(sys_get_temp_dir(), 'imp'); file_put_contents($f, $content); return $f; }

    public function testImportsRowsAndAssignsCodes(): void {
        $r = students_import_csv($this->csv("first_name,last_name,gender,dob,phone\nNimal,Perera,M,2006-04-15,0771\nKumari,Silva,female,15/04/2007,0772\n"));
        $this->assertSame(2, $r['added']); $this->assertSame(0, $r['skipped']);
        $row = row('SELECT * FROM students WHERE first_name=?', ['Kumari']);
        $this->assertSame('Female', $row['gender']); $this->assertSame('2007-04-15', $row['dob']); $this->assertMatchesRegularExpression('/^STU-\d{4}$/', $row['code']);
    }
    public function testSingleNameColumnIsSplitAndSemicolonsAndBomAreAccepted(): void {
        $r = students_import_csv($this->csv("\xEF\xBB\xBFName;Phone\nAmal Kumara Jayasena;0773\n"));
        $this->assertSame(1, $r['added']); $s = row('SELECT * FROM students'); $this->assertSame('Amal Kumara', $s['first_name']); $this->assertSame('Jayasena', $s['last_name']);
    }
    public function testDuplicateCodeAndNicAreSkippedNotOverwritten(): void {
        students_import_csv($this->csv("code,first_name,nic\nDM-1,First,111\n"));
        $r = students_import_csv($this->csv("code,first_name,nic\nDM-1,Second,222\nDM-2,Third,111\nDM-3,Fourth,333\n"));
        $this->assertSame(1, $r['added']); $this->assertSame(2, $r['skipped']);
        $this->assertSame('First', val("SELECT first_name FROM students WHERE code='DM-1'"));
    }
    public function testBadRowsAreReportedAndGoodRowsStillImport(): void {
        $r = students_import_csv($this->csv("first_name,dob\n,2006-01-01\nOk,not-a-date\n"));
        $this->assertSame(1, $r['added']); $this->assertSame(1, $r['skipped']); $this->assertNotEmpty($r['errors']); $this->assertNull(val("SELECT dob FROM students WHERE first_name='Ok'"));
    }
    public function testFileWithoutNameColumnIsRejected(): void {
        $r = students_import_csv($this->csv("phone,email\n0771,a@b.c\n")); $this->assertNotNull($r['fatal']); $this->assertSame(0, $r['added']);
    }
    public function testScriptInNameIsStoredAsTextNotExecutedOnOutput(): void {
        students_import_csv($this->csv("first_name\n<script>alert(1)</script>\n")); $this->assertSame('&lt;script&gt;alert(1)&lt;/script&gt;', e(val('SELECT first_name FROM students')));
    }
}
