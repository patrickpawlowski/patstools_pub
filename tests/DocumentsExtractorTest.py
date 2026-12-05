import io
import json
from pathlib import Path
import subprocess
import sys
import tarfile
import tempfile
import unittest


SOURCE = (Path(__file__).parents[1] / 'sugarutils.php').read_text().split("return <<<'PYTHON'\n", 1)[1].split('\nPYTHON;', 1)[0]
NAME = 'example_cloud_2026_12_03T16_40+00_00_v26.2.1_docs.tar.gz'


class DocumentsExtractorTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.archive = self.root / NAME

    def build(self, entries):
        with tarfile.open(self.archive, 'w:gz') as tar:
            for name, content in entries:
                info = tarfile.TarInfo(name)
                if content is None:
                    info.type = tarfile.SYMTYPE
                    info.linkname = '../outside'
                    tar.addfile(info)
                else:
                    info.size = len(content)
                    tar.addfile(info, io.BytesIO(content))

    def run_tool(self, answer='EXTRACT\n'):
        return subprocess.run([sys.executable, '-c', SOURCE, str(self.archive), str(self.root)],
                              input=answer, text=True, capture_output=True)

    def test_extracts_direct_and_nested_files_and_logs_minutes(self):
        self.build([('./upload/plain', b'one'), ('upload/05e/uuid', b'two')])
        (self.root / 'upload').mkdir()
        (self.root / 'upload/plain').write_bytes(b'old')
        result = self.run_tool()
        self.assertEqual(result.returncode, 0, result.stderr)
        self.assertEqual((self.root / 'upload/plain').read_bytes(), b'one')
        self.assertEqual((self.root / 'upload/05e/uuid').read_bytes(), b'two')
        log = json.loads((self.root / 'cloud_support/untar.log').read_text().splitlines()[-1])
        self.assertEqual(log['Result'], 'complete')
        self.assertEqual(log['Files'], 2)
        self.assertIn('Minutes', log)
        self.assertTrue(self.archive.exists())

    def test_cancel(self):
        self.build([('upload/plain', b'one')])
        self.assertEqual(self.run_tool('no\n').returncode, 0)
        self.assertFalse((self.root / 'upload').exists())

    def test_unknown_filename(self):
        self.build([('upload/plain', b'one')])
        self.archive = self.archive.rename(self.root / 'customer.tar.gz')
        self.assertIn('unfamiliar', self.run_tool().stdout)
        self.assertFalse((self.root / 'upload').exists())

    def test_nested_customer_layout_stays_manual(self):
        self.build([('var/www/html/sugar/upload/plain', b'one')])
        self.assertIn('No files extracted', self.run_tool().stdout)
        self.assertFalse((self.root / 'upload').exists())

    def test_rejects_unsafe_entries_after_sample(self):
        for bad in ['/outside', 'upload/../../outside', 'upload/link']:
            with self.subTest(bad=bad):
                entries = [('upload/file' + str(n), b'ok') for n in range(10)]
                entries.append((bad, None if bad.endswith('link') else b'bad'))
                self.build(entries)
                self.assertEqual(self.run_tool().returncode, 1)
                log = (self.root / 'cloud_support/untar.log').read_text().splitlines()[-1]
                self.assertIn('FAILED', log)
                self.assertFalse((self.root / 'upload/link').exists())

    def test_destination_symlink_rejected(self):
        self.build([('upload/plain', b'one')])
        (self.root / 'outside').mkdir()
        (self.root / 'upload').symlink_to(self.root / 'outside', target_is_directory=True)
        self.assertEqual(self.run_tool().returncode, 1)
        self.assertFalse((self.root / 'outside/plain').exists())

    def test_truncated_gzip_does_not_report_success(self):
        self.build([('upload/plain', b'one')])
        self.archive.write_bytes(self.archive.read_bytes()[:-8])
        result = self.run_tool()
        self.assertEqual(result.returncode, 1)
        self.assertNotIn('Completed:', result.stdout)


if __name__ == '__main__':
    unittest.main()
