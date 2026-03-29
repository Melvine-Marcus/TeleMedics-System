import glob, pathlib
marker = "// Direct access test support for Module Manager 'Test Handler'"
snippet = """
// Direct access test support for Module Manager 'Test Handler'
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'])) {
    echo '<div style="padding:20px; font-family:Arial, sans-serif; background:#f8f9fa; color:#333;">';
    echo '<h2>Module Handler loaded successfully</h2>';
    echo '<p>Module class is available for your integration.</p>';
    echo '</div>';
    exit;
}
"""
for path in glob.glob('modules/*.php'):
    p = pathlib.Path(path)
    text = p.read_text(encoding='utf-8')
    if marker in text:
        text = text.split(marker)[0].rstrip() + '\n'
    text = text.strip() + '\n\n' + snippet
    p.write_text(text, encoding='utf-8')
print('Done', len(glob.glob('modules/*.php')), 'files')
