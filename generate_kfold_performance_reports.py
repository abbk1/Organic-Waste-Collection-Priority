from pathlib import Path

import matplotlib

matplotlib.use("Agg")

import matplotlib.pyplot as plt
import pandas as pd
from sklearn.base import clone
from sklearn.ensemble import GradientBoostingClassifier, RandomForestClassifier
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import (
    ConfusionMatrixDisplay,
    classification_report,
    confusion_matrix,
)
from sklearn.model_selection import StratifiedKFold
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import StandardScaler
from sklearn.tree import DecisionTreeClassifier
from sklearn.utils.class_weight import compute_sample_weight


BASE_DIR = Path(__file__).resolve().parent
DATA_PATH = BASE_DIR / "data" / "Dataset_encoded.csv"
OUTPUT_DIR = BASE_DIR / "data" / "kfold_performance_reports"
CLASS_LABELS = ["Low", "Medium", "High"]
RANDOM_STATE = 42
N_SPLITS = 5


def build_models():
    return {
        "Gradient Boosting": GradientBoostingClassifier(random_state=RANDOM_STATE),
        "Random Forest": RandomForestClassifier(
            n_estimators=300,
            class_weight="balanced",
            random_state=RANDOM_STATE,
            n_jobs=-1,
        ),
        "Decision Tree": DecisionTreeClassifier(class_weight="balanced", random_state=RANDOM_STATE),
        "Logistic Regression": Pipeline(
            steps=[
                ("scaler", StandardScaler()),
                ("model", LogisticRegression(max_iter=2000, class_weight="balanced", random_state=RANDOM_STATE)),
            ]
        ),
    }


def fit_model(model_name, estimator, x_train, y_train):
    model = clone(estimator)
    if model_name == "Gradient Boosting":
        sample_weight = compute_sample_weight(class_weight="balanced", y=y_train)
        model.fit(x_train, y_train, sample_weight=sample_weight)
    else:
        model.fit(x_train, y_train)
    return model


def save_matrix_plot(model_name, matrix):
    slug = model_name.lower().replace(" ", "_")
    png_path = OUTPUT_DIR / f"{slug}_kfold_confusion_matrix.png"

    fig, ax = plt.subplots(figsize=(7, 6))
    display = ConfusionMatrixDisplay(confusion_matrix=matrix, display_labels=CLASS_LABELS)
    display.plot(ax=ax, cmap="Blues", values_format="d", colorbar=False)
    ax.set_title(f"{model_name} 5-Fold Out-of-Fold Confusion Matrix")
    ax.set_xlabel("Predicted priority")
    ax.set_ylabel("Actual priority")
    fig.tight_layout()
    fig.savefig(png_path, dpi=180)
    plt.close(fig)


def main():
    OUTPUT_DIR.mkdir(parents=True, exist_ok=True)

    encoded_df = pd.read_csv(DATA_PATH)
    x = encoded_df.drop(columns=["collection_priority", "collection_priority_code"])
    y = encoded_df["collection_priority"]
    splitter = StratifiedKFold(n_splits=N_SPLITS, shuffle=True, random_state=RANDOM_STATE)

    report_rows = []
    matrix_rows = []

    for model_name, estimator in build_models().items():
        y_true_all = []
        y_pred_all = []

        for train_index, test_index in splitter.split(x, y):
            x_train, x_test = x.iloc[train_index], x.iloc[test_index]
            y_train, y_test = y.iloc[train_index], y.iloc[test_index]
            model = fit_model(model_name, estimator, x_train, y_train)
            predictions = model.predict(x_test)
            y_true_all.extend(y_test.tolist())
            y_pred_all.extend(predictions.tolist())

        matrix = confusion_matrix(y_true_all, y_pred_all, labels=CLASS_LABELS)
        matrix_df = pd.DataFrame(matrix, index=CLASS_LABELS, columns=CLASS_LABELS)
        slug = model_name.lower().replace(" ", "_")
        matrix_df.to_csv(OUTPUT_DIR / f"{slug}_kfold_confusion_matrix.csv")
        save_matrix_plot(model_name, matrix)

        for actual_label, row in zip(CLASS_LABELS, matrix):
            for predicted_label, count in zip(CLASS_LABELS, row):
                matrix_rows.append(
                    {
                        "model": model_name,
                        "actual": actual_label,
                        "predicted": predicted_label,
                        "count": int(count),
                    }
                )

        report = classification_report(
            y_true_all,
            y_pred_all,
            labels=CLASS_LABELS,
            output_dict=True,
            zero_division=0,
        )
        for label, values in report.items():
            if isinstance(values, dict):
                report_rows.append(
                    {
                        "model": model_name,
                        "class": label,
                        "precision": values.get("precision"),
                        "recall": values.get("recall"),
                        "f1_score": values.get("f1-score"),
                        "support": values.get("support"),
                    }
                )
            else:
                report_rows.append(
                    {
                        "model": model_name,
                        "class": label,
                        "precision": None,
                        "recall": None,
                        "f1_score": values,
                        "support": len(y_true_all),
                    }
                )

    pd.DataFrame(report_rows).to_csv(OUTPUT_DIR / "kfold_classification_reports.csv", index=False)
    pd.DataFrame(matrix_rows).to_csv(OUTPUT_DIR / "kfold_confusion_matrices_long.csv", index=False)

    print(f"Saved k-fold performance reports to: {OUTPUT_DIR}")


if __name__ == "__main__":
    main()
