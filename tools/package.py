"""Package only the staging subscription plugin, never the theme or enquiry queue."""
from pathlib import Path
import argparse
import hashlib
import zipfile

ROOT = Path(__file__).resolve().parents[1]
SOURCE = ROOT / 'wordpress' / 'bilvask-subscriptions'
parser = argparse.ArgumentParser()
parser.add_argument('--check', action='store_true')
args = parser.parse_args()
files = sorted(p for p in SOURCE.rglob('*') if p.is_file())
assert files and (SOURCE / 'bilvask-subscriptions.php').is_file()
for p in files:
    assert p.suffix in {'.php', '.css', '.txt'}, f'Unexpected package file: {p}'
    assert p.name not in {'wp-config.php', '.env'}
if args.check:
    print(f'Package boundary verified: {len(files)} plugin files; no theme/enquiry/database files.')
else:
    target = ROOT / 'artifacts' / 'bilvask-subscriptions-0.1.1.zip'
    target.parent.mkdir(exist_ok=True)
    with zipfile.ZipFile(target, 'w', zipfile.ZIP_DEFLATED) as z:
        for p in files:
            z.write(p, Path(SOURCE.name) / p.relative_to(SOURCE))
    digest = hashlib.sha256(target.read_bytes()).hexdigest()
    target.with_suffix('.sha256').write_text(digest + '\n', encoding='ascii')
    print(f'{target}\nSHA256 {digest}')
