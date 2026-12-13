"""Check single-page German EUR test invoices using PyMuPDF."""
import sys

import fitz


def check(path):
    with fitz.open(path) as pdf:
        words = pdf[0].get_text("words")

    def row(y):
        return sorted((w for w in words if abs(w[1] - y) < 1), key=lambda w: w[0])

    def header(label):
        return next(w[1] for w in words if w[4] == label)

    start = header("Menge")
    summary = header("Steuerzusammenfassung")
    end = min(w[1] for w in words if w[1] > summary and w[4] in ("Zimmer", "Steuerlich"))
    for top, bottom, labels in [
        (start, summary, ["Menge", "Einzelpreis", "Netto", "USt-Satz", "Steuer", "Brutto"]),
        (summary, end, ["Steuersatz", "Netto", "Steuer", "Brutto"]),
    ]:
        headings = row(top)[1:]
        if [w[4].replace("Brutto-Einzelpreis", "Einzelpreis") for w in headings] != labels:
            raise ValueError(f"{path} unexpected headings at {top}")
        rates = [w for w in words if top < w[1] < bottom and w[4] == "%"]
        if not rates:
            raise ValueError(f"{path} missing rates at {top}")
        for rate in rates:
            values = [w for w in row(rate[1]) if w[4] in ("EUR", "%", "1")]
            if len(values) != len(labels):
                raise ValueError(f"{path} incomplete row at {rate[1]}")
            for label, heading, value in zip(labels, headings, values):
                if abs(heading[2] - value[2]) > 0.5:
                    raise ValueError(f"{path} {label} misaligned at {rate[1]}")
    print("OK", path)


if __name__ == "__main__":
    if len(sys.argv) < 2:
        sys.exit("python tests/phase3c3-layout.py FILE.pdf [...]")
    for filename in sys.argv[1:]:
        check(filename)
