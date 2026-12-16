<?php
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

$error = '';
$rows = null;
$seq = trim($_POST['sequence'] ?? '');
$acc = strtoupper(trim($_POST['accession'] ?? ''));
$family = $_POST['family'] ?? 'all';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $upload = $_FILES['seqfile'] ?? null;
    $hasFile = $upload && $upload['error'] !== UPLOAD_ERR_NO_FILE;
    $given = ($seq !== '') + ($acc !== '') + $hasFile;
    $tmp = null;
    $query = '';

    if (!preg_match('/^(all|GH([1-9]|[1-9]\d|1[0-8]\d|19[0-5]))$/D', $family)) {
        $error = 'Choose a family from the list.';
    } elseif ($given !== 1) {
        $error = 'Fill in exactly one of: sequence, UniProt code or file.';
    } elseif ($acc !== '') {
        if (preg_match('/^[A-Z0-9]{6,10}(-\d+)?$/D', $acc)) $query = $acc;
        else $error = 'Enter only the accession, for example Q59001.';
    } else {
        $text = $seq;
        if ($hasFile) {
            if ($upload['error'] !== UPLOAD_ERR_OK || $upload['size'] > 1000000)
                $error = 'Upload a FASTA file smaller than 1 MB.';
            else
                $text = trim(file_get_contents($upload['tmp_name']));
        }
        if (!$error) {
            if ($text === '') $error = 'The sequence is empty.';
            else {
                if ($text[0] !== '>') $text = ">query\n" . $text;
                $tmp = tempnam(sys_get_temp_dir(), 'q');
                file_put_contents($tmp, str_replace("\r", '', $text) . "\n");
                $query = $tmp;
            }
        }
    }

    if (!$error) {
        set_time_limit(300);
        $errFile = tempnam(sys_get_temp_dir(), 'e');
        $cmd = 'bash ' . escapeshellarg(__DIR__ . '/run_blast.sh') . ' '
             . escapeshellarg($query) . ' ' . escapeshellarg($family)
             . ' 2>' . escapeshellarg($errFile);
        exec($cmd, $lines, $status);
        if ($status !== 0) $error = 'Search failed: ' . trim(file_get_contents($errFile));
        else $rows = array_map(fn($l) => explode("\t", $l), $lines);
        unlink($errFile);
    }
    if ($tmp) unlink($tmp);
}
$cols = ['Query', 'Hit', 'Identity %', 'Coverage %', 'E-value', 'Bit score', 'Description'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>CAZy GH BLAST search</title>
<style>
  body { margin:0; font-family:"Source Sans 3",Ubuntu,sans-serif; background:#f3f7f6; color:#14302d; }
  .github-pages-warning {
    margin: 0;
    padding: 1rem max(1rem, calc(50% - 30rem));
    border-bottom: 3px solid #a45a00;
    background: #fff3cd;
    color: #7a4300;
    font-size: 1rem;
    line-height: 1.5;
  }
  .github-pages-warning strong {
    display: block;
    font-size: 1.05rem;
  }
  header { background:#0f4c45; color:#fff; padding:2rem max(1rem, calc(50% - 30rem)); }
  h1 { margin:0 0 .4rem; }
  main { max-width:60rem; margin:auto; padding:1rem; }
  label { display:block; font-weight:600; margin:1rem 0 .3rem; }
  textarea, input[type=text], select { width:100%; box-sizing:border-box; padding:.6rem; font:inherit; border:1px solid #8aa8a3; border-radius:4px; }
  textarea { font-family:monospace; }
  button { margin-top:1.2rem; padding:.7rem 1.6rem; font:inherit; font-weight:700; background:#d9a21b; border:0; border-radius:4px; cursor:pointer; }
  .error { background:#fde8e6; padding:.8rem; border-left:4px solid #b3261e; }
  .summary { background:#fff3d1; padding:.8rem; border-left:4px solid #d9a21b; white-space:pre-wrap; }
  .scroll { overflow-x:auto; }
  table { border-collapse:collapse; width:100%; font-size:.9rem; }
  th, td { text-align:left; padding:.4rem .6rem; border-bottom:1px solid #cfdedb; }
</style>
</head>
<body>
<aside class="github-pages-warning" role="alert" aria-label="Server compatibility warning">
  <strong>This project does not work on GitHub Pages.</strong>
  GitHub Pages cannot run the PHP and BLAST tools required here. Please visit the <strong>IQS private server</strong> to run the CAZy GH BLAST search.
</aside>
<header>
  <h1>CAZy GH BLAST search</h1>
  <p>Compare a protein sequence with glycoside hydrolase families GH1 to GH195.</p>
</header>
<main>
  <form method="post" enctype="multipart/form-data">
    <p>Use one of the three inputs.</p>
    <label for="sequence">Protein sequence (FASTA or plain)</label>
    <textarea id="sequence" name="sequence" rows="8"><?= h($seq) ?></textarea>

    <label for="accession">UniProt accession code</label>
    <input type="text" id="accession" name="accession" value="<?= h($acc) ?>" placeholder="D9PZ08">

    <label for="seqfile">Sequence file</label>
    <input type="file" id="seqfile" name="seqfile" accept=".fasta,.fa,.faa,.txt">

    <label for="family">CAZy family</label>
    <select id="family" name="family">
      <option value="all">All GH families</option>
      <?php for ($i = 1; $i <= 195; $i++): ?>
        <option <?= $family === "GH$i" ? 'selected' : '' ?>>GH<?= $i ?></option>
      <?php endfor; ?>
    </select>

    <button type="submit">Run BLAST</button>
  </form>

  <?php if ($error): ?>
    <p class="error"><?= h($error) ?></p>
  <?php elseif ($rows !== null): ?>
    <h2><?= count($rows) ?> hits</h2>
    <?php
      // Count each query and protein pair once per family
      $seen = [];
      foreach ($rows as $r)
          if (preg_match('/^(GH\d+)-/', $r[1], $m) || preg_match('/^(GH\d+)-/', $r[6] ?? '', $m))
              $seen[$m[1]][$r[0] . ' ' . $r[1]] = true;
      $counts = array_map('count', $seen);
      uksort($counts, 'strnatcmp');   // GH1, GH2, ... GH195
      $parts = [];
      foreach ($counts as $fam => $n) $parts[] = "$fam-$n";
      $summary = $parts ? implode('  ', $parts) : 'none found (hit IDs have no GHX- prefix)';
    ?>
    <?php if (!$rows): ?>
      <p>No matches below E-value 1e-5. Try all families or another sequence.</p>
    <?php else:
      $txt = "Sequence hits per family: " . $summary . "\n\n" . implode("\t", $cols) . "\n" . implode("\n", array_map(fn($r) => implode("\t", $r), $rows)) . "\n"; ?>
      <p><a download="blast_results.txt" href="data:text/plain;base64,<?= base64_encode($txt) ?>">Download results (.txt)</a></p>
      <p class="summary"><strong>Sequence hits per family:</strong> <?= h($summary) ?></p>
      <div class="scroll"><table>
        <tr><?php foreach ($cols as $c): ?><th><?= h($c) ?></th><?php endforeach; ?></tr>
        <?php foreach ($rows as $r): ?>
          <tr><?php foreach ($r as $v): ?><td><?= h($v) ?></td><?php endforeach; ?></tr>
        <?php endforeach; ?>
      </table></div>
    <?php endif; ?>
  <?php endif; ?>
</main>
</body>
</html>
