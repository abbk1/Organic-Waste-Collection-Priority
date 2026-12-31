from pathlib import Path

import joblib
import matplotlib

matplotlib.use("Agg")

import matplotlib.pyplot as plt
import pandas as pd
from sklearn.ensemble import RandomForestClassifier
from sklearn.metrics import ConfusionMatrixDisplay, confusion_matrix
from sklearn.model_selection import train_test_split


BASE_DIR = Path(__file__).resolve().parent
DATA_PATH = BASE_DIR / "data" / "Dataset_encoded.csv"
BEST_MODEL_PATH = BASE_DIR / "models" / "best_priority_model_kfold.joblib"
OUTPUT_DIR = BASE_DIR / "data" / "confusion_matrices"
CLASS_LABELS = ["Low", "Medium", "High"]


def load_encoded_data(feature_columns):
    df = pd.read_csv(DATA_PATH)
    y = df["collection_priority"]
    x = df.drop(columns=[column for column in ["collection_priority", "collection_priority_code"] if column in df.columns])
    x = x.reindex(columns=feature_columns, fill_value=0)
    return train_test_split(x, y, test_size=0.20, random_state=42, stratify=y)


def save_confusion_matrix(model_name, y_true, y_pred):
    matrix = confusion_matrix(y_true, y_pred, labels=CLASS_LABELS)
    matrix_df = pd.DataFrame(matrix, index=CLASS_LABELS, columns=CLASS_LABELS)

    slug = model_name.lower().replace(" ", "_")
    csv_path = OUTPUT_DIR / f"{slug}_confusion_matrix.csv"
    png_path = OUTPUT_DIR / f"{slug}_confusion_matrix.png"

    matrix_df.to_csv(csv_path)

    fig, ax = plt.subplots(figsize=(7, 6))
    display = ConfusionMatrixDisplay(confusion_matrix=matrix, display_labels=CLASS_LABELS)
    display.plot(ax=ax, cmap="Blues", values_format="d", colorbar=False)
    ax.set_title(f"{model_name} Confusion Matrix")
    ax.set_xlabel("Predicted priority")
    ax.set_ylabel("Actual priority")
    fig.tight_layout()
    fig.savefig(png_path, dpi=180)
    plt.close(fig)

    return csv_path, png_path, matrix_df


def main():
    OUTPUT_DIR.mkdir(parents=True, exist_ok=True)

    bundle = joblib.load(BEST_MODEL_PATH)
    feature_columns = bundle["feature_columns"]
    best_model = bundle["model"]
    best_model_name = bundle.get("best_model_name", "Best Model")

    x_train, x_test, y_train, y_test = load_encoded_data(feature_columns)

    random_forest = RandomForestClassifier(
        n_estimators=300,
        class_weight="balanced",
        random_state=42,
        n_jobs=-1,
    )
    random_forest.fit(x_train, y_train)

    results = [
        (best_model_name, best_model.predict(x_test)),
        ("Random Forest", random_forest.predict(x_test)),
    ]

    for model_name, predictions in results:
        csv_path, png_path, matrix_df = save_confusion_matrix(model_name, y_test, predictions)
        print(f"\n{model_name}")
        print(matrix_df)
        print(f"CSV: {csv_path}")
        print(f"PNG: {png_path}")


if __name__ == "__main__":
    main()
