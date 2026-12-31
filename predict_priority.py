"""
Use the trained smart-waste priority model from Python.

This script accepts raw bin inputs, recreates the same engineered features used
during training, loads the k-fold-selected Gradient Boosting model, and predicts
the collection priority.

Example:
    python predict_priority.py --bin-capacity 100 --fill-level 12 --waste-type Organic --temperature 36 --humidity 75 --weather-condition Sunny
"""

from __future__ import annotations

import argparse
import json
from pathlib import Path
from typing import Any

import joblib
import pandas as pd


BASE_DIR = Path(__file__).resolve().parent
DEFAULT_MODEL_PATH = BASE_DIR / "models" / "best_priority_model_kfold.joblib"


def group_weather_condition(value: str) -> str:
    """Group raw weather text into the same categories used during training."""
    value = str(value).strip().lower()

    if any(token in value for token in ["rain", "drizzle", "shower", "thunder"]):
        return "Rainy/Stormy"
    if any(token in value for token in ["mist", "fog", "haze", "smoky"]):
        return "Mist/Fog/Haze"
    if any(token in value for token in ["sandstorm", "dust"]):
        return "Dust/Sandstorm"
    if any(token in value for token in ["cloud", "overcast"]):
        return "Cloudy/Overcast"
    if any(token in value for token in ["sunny", "clear"]):
        return "Sunny/Clear"

    return "Other"


def group_waste_type(value: str) -> str:
    """Group waste type while keeping organic waste separate for priority logic."""
    value = str(value).strip().lower()

    if value in {"organic", "food", "kitchen", "green", "biodegradable"}:
        return "Organic"
    if value == "mixed":
        return "Mixed"
    if value in {"paper", "plastic", "metal", "glass", "cardboard"}:
        return "Recyclable/Inorganic"

    return "Other"


def temperature_level(value: float) -> str:
    if value < 27:
        return "Low"
    if value < 32:
        return "Moderate"
    if value < 35:
        return "High"
    return "Very High"


def humidity_level(value: float) -> str:
    if value < 50:
        return "Low"
    if value < 60:
        return "Moderate"
    if value < 70:
        return "High"
    return "Very High"


def normalized_risk(level: str) -> float:
    return {
        "Low": 0.0,
        "Moderate": 0.33,
        "High": 0.67,
        "Very High": 1.0,
    }.get(level, 0.0)


def build_features(
    *,
    bin_capacity: float,
    fill_level: float,
    waste_type: str,
    temperature: float,
    humidity: float,
    weather_condition: str,
) -> tuple[pd.DataFrame, dict[str, Any]]:
    """
    Convert raw input values into the exact model-ready feature columns.

    Returns:
        features_df: one-row dataframe in model-ready format.
        explanation: derived values useful for display and debugging.
    """
    capacity = max(float(bin_capacity), 1.0)
    clean_fill_level = min(max(float(fill_level), 0.0), capacity)
    clean_temperature = float(temperature)
    clean_humidity = min(max(float(humidity), 0.0), 100.0)

    fill_percentage = round((clean_fill_level / capacity) * 100, 2)
    waste_group = group_waste_type(waste_type)
    weather_group = group_weather_condition(weather_condition)
    is_organic = int(waste_group == "Organic")

    temp_level = temperature_level(clean_temperature)
    hum_level = humidity_level(clean_humidity)
    normalized_temperature = normalized_risk(temp_level)
    normalized_humidity = normalized_risk(hum_level)

    row = {
        "bin_capacity": capacity,
        "fill_percentage": fill_percentage,
        "is_organic": is_organic,
        "temperature": clean_temperature,
        "humidity": clean_humidity,
        "heat_humidity_risk": round(normalized_temperature * normalized_humidity, 3),
        "organic_heat_risk": round(is_organic * normalized_temperature, 3),
        "organic_humidity_risk": round(is_organic * normalized_humidity, 3),
        "tropical_risk_flag": int(clean_temperature >= 30 and clean_humidity >= 70),
        "fill_level_iqr_outlier": int(clean_fill_level > 12.42),
        "weather_condition_Cloudy_Overcast": int(weather_group == "Cloudy/Overcast"),
        "weather_condition_Dust_Sandstorm": int(weather_group == "Dust/Sandstorm"),
        "weather_condition_Mist_Fog_Haze": int(weather_group == "Mist/Fog/Haze"),
        "weather_condition_Rainy_Stormy": int(weather_group == "Rainy/Stormy"),
        "weather_condition_Sunny_Clear": int(weather_group == "Sunny/Clear"),
    }

    explanation = {
        "bin_capacity": capacity,
        "fill_level": clean_fill_level,
        "fill_percentage": fill_percentage,
        "waste_type_group": waste_group,
        "weather_condition_group": weather_group,
        "temperature_risk_level": temp_level,
        "humidity_risk_level": hum_level,
        "available_classes": ["Low", "Medium", "High"],
        "note": "The trained model does not include an Urgent class because the training data had no Urgent records.",
    }

    return pd.DataFrame([row]), explanation


def load_model(model_path: Path = DEFAULT_MODEL_PATH) -> dict[str, Any]:
    """Load the saved model bundle."""
    if not model_path.exists():
        raise FileNotFoundError(f"Model file not found: {model_path}")
    return joblib.load(model_path)


def predict_priority(
    *,
    bin_capacity: float,
    fill_level: float,
    waste_type: str,
    temperature: float,
    humidity: float,
    weather_condition: str,
    model_path: Path = DEFAULT_MODEL_PATH,
) -> dict[str, Any]:
    """Predict collection priority from raw bin and climate parameters."""
    bundle = load_model(model_path)
    model = bundle["model"]
    feature_columns = bundle["feature_columns"]

    features_df, explanation = build_features(
        bin_capacity=bin_capacity,
        fill_level=fill_level,
        waste_type=waste_type,
        temperature=temperature,
        humidity=humidity,
        weather_condition=weather_condition,
    )

    features_df = features_df.reindex(columns=feature_columns, fill_value=0)
    prediction = str(model.predict(features_df)[0])

    probabilities: dict[str, float] = {}
    confidence = None
    if hasattr(model, "predict_proba"):
        proba = model.predict_proba(features_df)[0]
        probabilities = {
            str(class_name): round(float(probability), 4)
            for class_name, probability in zip(model.classes_, proba)
        }
        confidence = probabilities.get(prediction)

    model_prediction = prediction
    model_confidence = confidence
    model_probabilities = probabilities.copy()

    if explanation["fill_percentage"] >= 100:
        prediction = "High"
        confidence = 1.0
        probabilities = {
            "High": 1.0,
            "Medium": 0.0,
            "Low": 0.0,
        }
        explanation["rule_override"] = "Fill percentage reached 100%, so priority was raised to High."
        explanation["note"] = (
            "A full-bin business rule overrode the trained model output. "
            "The trained model does not include an Urgent class because the training data had no Urgent records."
        )

    return {
        "predicted_priority": prediction,
        "confidence": confidence,
        "probabilities": probabilities,
        "recommended_action": recommended_action(prediction),
        "model_predicted_priority": model_prediction,
        "model_confidence": model_confidence,
        "model_probabilities": model_probabilities,
        "model_name": bundle.get("best_model_name", "Unknown model"),
        "input_features": features_df.iloc[0].to_dict(),
        "explanation": explanation,
    }


def recommended_action(priority: str) -> str:
    if priority == "High":
        return "Collect today"
    if priority == "Medium":
        return "Monitor and schedule soon"
    return "Normal schedule"


def parse_args() -> argparse.Namespace:
    parser = argparse.ArgumentParser(description="Predict organic waste collection priority.")
    parser.add_argument("--bin-capacity", type=float, required=True, help="Bin capacity, e.g. 100")
    parser.add_argument("--fill-level", type=float, required=True, help="Current fill amount, e.g. 12")
    parser.add_argument("--waste-type", required=True, help="Organic, Mixed, Paper, Plastic, Metal")
    parser.add_argument("--temperature", type=float, required=True, help="Temperature in Celsius")
    parser.add_argument("--humidity", type=float, required=True, help="Relative humidity percentage")
    parser.add_argument("--weather-condition", required=True, help="Sunny, Rainy, Cloudy, Clear, etc.")
    parser.add_argument("--model-path", default=str(DEFAULT_MODEL_PATH), help="Path to .joblib model bundle")
    return parser.parse_args()


def main() -> None:
    args = parse_args()
    result = predict_priority(
        bin_capacity=args.bin_capacity,
        fill_level=args.fill_level,
        waste_type=args.waste_type,
        temperature=args.temperature,
        humidity=args.humidity,
        weather_condition=args.weather_condition,
        model_path=Path(args.model_path),
    )
    print(json.dumps(result, indent=2))


if __name__ == "__main__":
    main()
