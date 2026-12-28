# Senarai kata Taman Kata

Fail `ms.txt`, `en.txt` dan `ar.txt` disusun daripada sumber terbuka di bawah dan **tidak** tertakluk kepada lesen kod Ghiras. Kekalkan kredit dan fail lesen jika fail ini diedarkan semula.

| Fail | Sumber | Lesen |
| --- | --- | --- |
| `ms.txt` | [MyEja](https://github.com/xanda/MyEja) (kata dasar oleh Prof. Abdullah Hassan dan Puan Ainon Mohd., MIMOS Open Source Group) | GNU FDL (`LESEN-GFDL-1.2.txt`) |
| `ms.txt` | [Wordnet Bahasa](https://wn-msa.sourceforge.net/) (Francis Bond dan rakan-rakan) | MIT (`LESEN-WORDNET-BAHASA.txt`) |
| `en.txt` | [SCOWL](http://wordlist.aspell.net/) (Kevin Atkinson dan lain-lain), tahap 10 hingga 50, melalui pakej npm `wordlist-english` 1.2.1 | `LESEN-SCOWL.txt` |
| `ar.txt` | [Ayaspell](http://ayaspell.sourceforge.net/) (Mohamed Kebdani dan lain-lain), kamus Hunspell 3.2 | GPL 2.0 / LGPL 2.1 / MPL 1.1 (`LESEN-MPL-1.1.txt`) |
| `ar.txt` | Arabic WordNet (Musa Alkhalifa, Sabri Elkateb; Lahsen Abouenour, Karim Bouzoubaa, Paolo Rosso) melalui [Open Multilingual Wordnet](https://github.com/omwn/omw-data) | [CC BY-SA 3.0](https://creativecommons.org/licenses/by-sa/3.0/) |
| ketiga-tiganya | Kekerapan kata: [wordfreq](https://github.com/rspeer/wordfreq) 3.1.1 (Robyn Speer), termasuk data Google Books Ngrams (http://books.google.com/ngrams), Leeds Internet Corpus, Wikipedia, ParaCrawl, OpenSubtitles (http://www.opensubtitles.org/) dan SUBTLEX (Marc Brysbaert dan rakan-rakan; data SUBTLEX tersedia secara percuma) | [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/) |

## Perubahan yang dibuat (Disember 2026)

- Hanya kata 2 hingga 11 huruf, tanpa nama khas (Melayu dan Inggeris), tanda sempang atau singkatan. Kata dua huruf dipilih dengan tangan.
- Melayu dan Arab: kata daripada wordfreq dan Wordnet yang diterima oleh pemeriksa ejaan MyEja atau Ayaspell, ditambah kata dasar MyEja dan beberapa istilah ibadah.
- Arab: tanpa baris; bentuk dengan `ال` dan kebanyakan bentuk dengan huruf sambung (و، ف، ب، ل، ك) dibuang.
- Kata lucah, kesat, arak, judi dan dadah dibuang. Tapisan ini tidak sempurna; buang baris yang tidak sesuai jika terjumpa.

## Format

Kata biasa (3,000, paling kerap di atas) digunakan untuk petunjuk. Selepas satu baris kosong, kata lain. Satu kata sebaris; bagi bahasa Arab, `bentuk jubin<TAB>ejaan` jika hamzahnya berbeza. Kata boleh ditambah atau dibuang terus dalam fail; `WordPlotTest` menyemak formatnya.
