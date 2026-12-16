#!/bin/bash
# Usage: bash run_blast.sh QUERY_FASTA_or_UNIPROT_CODE [all|GH1..GH195]
query="$1"
family="${2:-all}"

tmp=$(mktemp) || exit 1
trap 'rm -f "$tmp"' EXIT

if [ ! -f "$query" ]; then      # not a file, so treat it as a UniProt code
    curl -sSfL --retry 2 "https://rest.uniprot.org/uniprotkb/$query.fasta" -o "$tmp" ||
        { echo "Could not download $query from UniProt" >&2; exit 1; }
    grep -q '^>' "$tmp" || { echo "No sequence found for $query" >&2; exit 1; }
    query="$tmp"
fi

# Keep every hit, so the family counts are complete
max=100000

blastp -query "$query" -db GH_db -evalue 1e-5 -max_target_seqs "$max" \
    -outfmt "6 qseqid sseqid pident qcovs evalue bitscore stitle" |
awk -F'\t' -v f="$family" 'f=="all" || index($2, f "-")==1 || index($7, f "-")==1'
exit "${PIPESTATUS[0]}"
