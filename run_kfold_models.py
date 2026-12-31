from pathlib import Path

import joblib
import pandas as pd
from sklearn.base import clone
from sklearn.ensemble import GradientBoostingClassifier, RandomForestClassifier
from sklearn.linear_model import LogisticRegression
from sklearn.metrics import accuracy_score, f1_score, precision_score, recall_score
from sklearn.model_selection import StratifiedKFold
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import StandardScaler
from sklearn.tree import DecisionTreeClassifier
from sklearn.utils.class_weight import compute_sample_weight


BASE_DIR = Path(__file__).resolve().parent
DATA_PATH = BASE_DIR / "data" / "Dataset_encoded.csv"
OLD_RESULTS_PATH = BASE_DIR / "data" / "model_comparison_results.csv"
KFOLD_SUMMARY_PATH = BASE_DIR / "data" / "kfold_model_comparison_results.csv"
KFOLD_FOLD_METRICS_PATH = BASE_DIR / "data" / "kfold_fold_metrics.csv"
KFOLD_COMPARISON_PATH = BASE_DIR / "data" / "kfold_vs_previous_split_results.csv"
KFOLD_MODEL_PATH = BASE_DIR / "models" / "best_priority_model_kfold.joblib"
RANDOM_STATE = 42
N_SPLITS = 5


def build_models():
    return {
        "Logistic Regression": Pipeline(
            steps=[
                ("scaler", StandardScaler()),
                ("model", LogisticRegression(max_iter=2000, class_weight="balanced", random_state=RANDOM_STATE)),
            ]
        ),
        "Decision Tree": DecisionTreeClassifier(class_weight="balanced", random_state=RANDOM_STATE),
        "Random Forest": RandomForestClassifier(
            n_estimators=300,
            class_weight="balanced",
            random_state=RANDOM_STATE,
            n_jobs=-1,
        ),
        "Gradient Boosting": GradientBoostingClassifier(random_state=RANDOM_STATE),
    }


def load_data():
    encoded_df = pd.read_csv(DATA_PATH)
    x = encoded_df.drop(columns=["collection_priority", "collection_priority_code"])
    y = encoded_df["collection_priority"]
    return x, y


def fit_model(model_name, estimator, x_train, y_train):
    model = clone(estimator)
    if model_name == "Gradient Boosting":
        sample_weight = compute_sample_weight(class_weight="balanced", y=y_train)
        model.fit(x_train, y_train, sample_weight=sample_weight)
    else:
        model.fit(x_train, y_train)
    return model


def evaluate_models(x, y):
    models = build_models()
    splitter = StratifiedKFold(n_splits=N_SPLITS, shuffle=True, random_state=RANDOM_STATE)
    fold_rows = []

    for model_name, estimator in models.items():
        for fold_number, (train_index, test_index) in enumerate(splitter.split(x, y), start=1):
            x_train, x_test = x.iloc[train_index], x.iloc[test_index]
            y_train, y_test = y.iloc[train_index], y.iloc[test_index]

            model = fit_model(model_name, estimator, x_train, y_train)
            predictions = model.predict(x_test)

            fold_rows.append(
                {
                    "model": model_name,
                    "fold": fold_number,
                    "accuracy": accuracy_score(y_test, predictions),
                    "precision_macro": precision_score(y_test, predictions, average="macro", zero_division=0),
                    "recall_macro": recall_score(y_test, predictions, average="macro", zero_division=0),
                    "f1_macro": f1_score(y_test, predictions, average="macro", zero_division=0),
                    "f1_weighted": f1_score(y_test, predictions, average="weighted", zero_division=0),
                }
            )

    return pd.DataFrame(fold_rows)


def summarize_results(fold_metrics):
    metric_columns = ["accuracy", "precision_macro", "recall_macro", "f1_macro", "f1_weighted"]
    summary = fold_metrics.groupby("model")[metric_columns].agg(["mean", "std"]).reset_index()
    summary.columns = [
        column[0] if column[1] == "" else f"{column[0]}_{column[1]}"
        for column in summary.columns
    ]
    return summary.sort_values(["f1_macro_mean", "accuracy_mean"], ascending=False)


def compare_with_previous_split(summary):
    if not OLD_RESULTS_PATH.exists():
        return None

    previous = pd.read_csv(OLD_RESULTS_PATH)
    comparison = summary.merge(previous, on="model", how="left", suffixes=("_kfold", "_previous_split"))
    comparison["accuracy_change"] = comparison["accuracy_mean"] - comparison["accuracy"]
    comparison["f1_macro_change"] = comparison["f1_macro_mean"] - comparison["f1_macro"]
    comparison["f1_weighted_change"] = comparison["f1_weighted_mean"] - comparison["f1_weighted"]
    return comparison


def save_best_kfold_model(x, y, summary):
    best_model_name = summary.iloc[0]["model"]
    model = build_models()[best_model_name]

    if best_model_name == "Gradient Boosting":
        sample_weight = compute_sample_weight(class_weight="balanced", y=y)
        model.fit(x, y, sample_weight=sample_weight)
    else:
        model.fit(x, y)

    KFOLD_MODEL_PATH.parent.mkdir(exist_ok=True)
    joblib.dump(
        {
            "model": model,
            "feature_columns": list(x.columns),
            "target_classes": sorted(y.unique()),
            "best_model_name": best_model_name,
            "cv_method": f"{N_SPLITS}-fold StratifiedKFold",
            "cv_summary": summary.to_dict(orient="records"),
        },
        KFOLD_MODEL_PATH,
    )
    return best_model_name


def main():
    x, y = load_data()
    fold_metrics = evaluate_models(x, y)
    summary = summarize_results(fold_metrics)
    comparison = compare_with_previous_split(summary)
    best_model_name = save_best_kfold_model(x, y, summary)

    fold_metrics.to_csv(KFOLD_FOLD_METRICS_PATH, index=False)
    summary.to_csv(KFOLD_SUMMARY_PATH, index=False)
    if comparison is not None:
        comparison.to_csv(KFOLD_COMPARISON_PATH, index=False)

    print(f"Dataset: {DATA_PATH}")
    print(f"Cross-validation: {N_SPLITS}-fold StratifiedKFold")
    print("\nK-fold summary:")
    print(summary.round(4).to_string(index=False))
    if comparison is not None:
        print("\nCompared with previous single split:")
        columns = ["model", "accuracy_change", "f1_macro_change", "f1_weighted_change"]
        print(comparison[columns].round(4).to_string(index=False))
    print(f"\nBest k-fold model: {best_model_name}")
    print(f"Saved fold metrics: {KFOLD_FOLD_METRICS_PATH}")
    print(f"Saved summary: {KFOLD_SUMMARY_PATH}")
    if comparison is not None:
        print(f"Saved comparison: {KFOLD_COMPARISON_PATH}")
    print(f"Saved fitted k-fold-selected model: {KFOLD_MODEL_PATH}")


if __name__ == "__main__":
    main()
