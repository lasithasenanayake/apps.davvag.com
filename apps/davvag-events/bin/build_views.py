from pathlib import Path
import json, sys
app=Path(__file__).resolve().parents[1]
manifest=json.loads((app/'app.json').read_text(encoding='utf-8'))
source=(app/'ui.html').read_text(encoding='utf-8')
count=0
check='--check' in sys.argv
for name,entry in manifest['components'].items():
    if entry['type']=='component' and name.endswith('-view'):
        target=app/entry['location']/name/'partial.html'
        if check:
            if target.read_text(encoding='utf-8')!=source:raise SystemExit(f'{name} differs from ui.html; regenerate route views.')
        else:target.write_text(source,encoding='utf-8')
        count+=1
print(f'{"Verified" if check else "Updated"} {count} route views from ui.html.')
