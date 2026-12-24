"""Détourage local des photos produit : calcule un masque (forme du produit) pour chaque photo.

Aucune image n'est modifiée ni envoyée où que ce soit : le masque est un simple fichier PNG en niveaux de gris,
blanc = produit, noir = fond. C'est le site qui l'applique ensuite sur la photo d'origine (pixels du produit intacts).

Utilisation : python detourage.py photos-a-detourer-XXXX.zip   (ou un dossier d'images)
Résultat    : un dossier « <nom>-masques » à côté de l'archive, à importer dans Admin > Fond des photos > Importer les masques.
"""
import sys
import zipfile
from io import BytesIO
from pathlib import Path

from PIL import Image, ImageOps
from rembg import new_session, remove

MODELE = "birefnet-general-lite"  # modèle hors ligne (~220 Mo, téléchargé une seule fois)
EXTENSIONS = {".jpg", ".jpeg", ".png", ".webp"}


def lire_images(source: Path):
    """Renvoie (nom_sans_extension, octets) pour chaque image de l'archive ou du dossier."""
    if source.is_dir():
        for fichier in sorted(source.iterdir()):
            if fichier.suffix.lower() in EXTENSIONS:
                yield fichier.stem, fichier.read_bytes()
        return
    with zipfile.ZipFile(source) as archive:
        for nom in sorted(archive.namelist()):
            chemin = Path(nom)
            if chemin.suffix.lower() in EXTENSIONS and not chemin.name.startswith("."):
                yield chemin.stem, archive.read(nom)


def main() -> int:
    if len(sys.argv) < 2:
        print("Glissez l'archive ZIP exportée depuis le site sur Detourage.bat.")
        return 1

    source = Path(sys.argv[1])
    if not source.exists():
        print(f"Introuvable : {source}")
        return 1

    sortie = source.parent / f"{source.stem}-masques"
    sortie.mkdir(exist_ok=True)

    images = list(lire_images(source))
    if not images:
        print("Aucune image trouvée.")
        return 1

    print(f"{len(images)} photo(s) à traiter. Premier lancement : le modèle se télécharge (une seule fois).")
    session = new_session(MODELE)
    echecs = 0

    for position, (nom, octets) in enumerate(images, start=1):
        cible = sortie / f"{nom}.png"
        if cible.exists():
            print(f"[{position}/{len(images)}] {nom} : déjà fait")
            continue
        try:
            # La photo est remise à l'endroit comme sur le site (orientation EXIF) pour que le masque ait la même taille.
            photo = ImageOps.exif_transpose(Image.open(BytesIO(octets))).convert("RGB")
            masque = remove(photo, session=session, only_mask=True)
            masque.convert("L").save(cible, optimize=True)
            print(f"[{position}/{len(images)}] {nom} : ok")
        except Exception as erreur:  # une photo en échec ne bloque pas les autres
            echecs += 1
            print(f"[{position}/{len(images)}] {nom} : ÉCHEC ({erreur})")

    print(f"\nTerminé : {len(images) - echecs} masque(s) dans « {sortie} ».")
    print("Dans le site : Fond des photos > Importer les masques, puis sélectionnez tous les fichiers de ce dossier.")
    return 0 if echecs == 0 else 2


if __name__ == "__main__":
    sys.exit(main())
