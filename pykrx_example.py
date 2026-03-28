from pykrx import stock
from pykrx import bond
import pandas as pd

# 출력 설정: 데이터프레임이 잘리지 않도록 설정
pd.set_option('display.max_columns', None)
pd.set_option('display.expand_frame_repr', False)

print("모듈이 성공적으로 로드되었습니다.")
print("-" * 30)

# 예제: 삼성전자 정보 가져오기
ticker = "005930"
name = stock.get_market_ticker_name(ticker)
print(f"종목코드: {ticker}, 종목명: {name}")

# 예제: 최근 영업일의 OHLCV 데이터 일부 출력
df = stock.get_market_ohlcv("20240311", "20240314", ticker)
print("\n삼성전자 주가 데이터 (최근):")
print(df)
